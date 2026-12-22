import { useCallback, useEffect, useRef, useState } from 'react';
import { toast } from 'sonner';
import { ApiError, api } from './api';
import { blankLayout } from './elements';
import { parseAiHtmlLayout } from './ai-layout-parser';
import { t } from './strings';
import type { AiAllowance, Asset, Design, Layout, Product } from './types';
import type { EditorActions, EditorState } from './use-editor-state';
import { DESIGN_28_MOCK } from './mock-design-28';
import { DESIGN_29_MOCK } from './mock-design-29';

const DEFAULT_PRODUCT = 'business-card';

/** The prompt a guest typed before being sent to log in; restored on return. */
export const PENDING_PROMPT_KEY = 'capai.pending_ai_prompt';

/** Register or log in, then come back to this exact editor URL. */
function goToAuth(via: 'register' | 'login') {
    const back = window.location.pathname + window.location.search;
    window.location.assign(
        `/editor/continue?via=${via}&return=${encodeURIComponent(back)}`,
    );
}

export interface SaveOptions {
    /** Autosave: report failures as a status instead of a toast. */
    auto?: boolean;
    /** The page is being hidden or closed. */
    keepalive?: boolean;
}

function readQuery() {
    const params = new URLSearchParams(window.location.search);
    const design = Number(params.get('design'));
    const mockId = params.get('mock');

    return {
        designId: Number.isInteger(design) && design > 0 ? design : null,
        productSlug: params.get('product') ?? DEFAULT_PRODUCT,
        mockId: mockId ? Number(mockId) : null,
    };
}

/** Keep the URL pointing at what is open, so a reload reopens it. */
function writeQuery(query: { design: number } | { product: string }) {
    const url = new URL(window.location.href);
    url.searchParams.delete('design');
    url.searchParams.delete('product');
    for (const [key, value] of Object.entries(query)) {
        url.searchParams.set(key, String(value));
    }
    window.history.replaceState(window.history.state, '', url);
}

function reportError(error: unknown, fallback: string) {
    if (error instanceof ApiError) {
        const details = error.details();
        toast.error(
            error.message || fallback,
            details.length ? { description: details.join('\n') } : undefined,
        );
    } else {
        toast.error(fallback);
    }
}

/**
 * Loading, saving (PUT /local: no AI tokens), AI generation and uploads.
 * A blank design is only created on the server at the first save or upload.
 */
export function useDesignSync(
    state: EditorState,
    actions: EditorActions,
    /** null for guests: AI generation needs an account. */
    initialAllowance: AiAllowance | null,
) {
    const [allowance, setAllowance] = useState(initialAllowance);
    /** The prompt of a guest who clicked Yarat: the sign-up modal is open. */
    const [guestPrompt, setGuestPrompt] = useState<string | null>(null);
    const [products, setProducts] = useState<Product[]>([]);
    const [assets, setAssets] = useState<Asset[]>([]);
    const [loading, setLoading] = useState(true);
    const [saving, setSaving] = useState(false);
    const [generating, setGenerating] = useState(false);
    const [autosaveError, setAutosaveError] = useState<string | null>(null);

    // Saves and AI calls read the newest state, not the one from their render.
    const latest = useRef(state);
    useEffect(() => {
        latest.current = state;
    });

    useEffect(() => {
        let cancelled = false;
        const { designId, productSlug, mockId } = readQuery();

        void (async () => {
            try {
                const [list, uploads, design] = await Promise.all([
                    api.products(),
                    api.assets(),
                    mockId === 28
                        ? Promise.resolve(DESIGN_28_MOCK)
                        : mockId === 29
                            ? Promise.resolve(DESIGN_29_MOCK)
                            : designId
                                ? api.design(designId).catch(() => null)
                                : Promise.resolve(null),
                ]);
                if (cancelled) {
                    return;
                }
                setProducts(list);
                setAssets(uploads);

                const product =
                    (design && list.find((p) => p.id === design.product_id)) ??
                    list.find((p) => p.slug === productSlug) ??
                    list[0];
                if (!product) {
                    toast.error(t.noProducts);

                    return;
                }
                if ((designId || mockId) && !design) {
                    toast.error(t.designNotFound);
                }

                // 🔍 DEBUG: Log the data source
                console.log('[DATA SOURCE]', {
                    source: mockId ? `MOCK design_${mockId}` : design ? 'API layout_json' : 'blank fallback',
                    designId,
                    mockId,
                    design: design ? { id: design.id, layout_json_pages: design.layout_json?.pages?.length } : null,
                });

                actions.load(
                    product,
                    design,
                    design?.layout_json ?? blankLayout(product, 2),
                );
                writeQuery(
                    design ? { design: design.id } : { product: product.slug },
                );
            } catch (error) {
                reportError(error, t.loadFailed);
            } finally {
                if (!cancelled) {
                    setLoading(false);
                }
            }
        })();

        return () => {
            cancelled = true;
        };
    }, [actions]);

    // HTML rendering: when _html_source is present, it's rendered as a preview
    // (extraction to Konva is deferred; users see the full AI-generated design)
    // Note: Extraction is disabled since HTML preview provides full visual fidelity

    /** Start over on another product (unsaved, nothing created on the server yet). */
    const switchProduct = useCallback(
        (product: Product) => {
            actions.load(product, null, blankLayout(product, 2));
            writeQuery({ product: product.slug });
        },
        [actions],
    );

    const ensureDesign = useCallback(async (): Promise<Design> => {
        const { design, product, layout } = latest.current;
        if (design) {
            return design;
        }
        const created = await api.createDesign(
            product!.id,
            layout!.pages.length === 1 ? 'single' : 'double',
            latest.current.title || undefined,
        );
        actions.attach(created);
        writeQuery({ design: created.id });

        return created;
    }, [actions]);

    // One save at a time; later calls wait for it, then save only if still needed.
    const inFlight = useRef<Promise<Design | null> | null>(null);
    // What the last successful save sent: `latest` can lag a render behind it.
    const lastSent = useRef<{ layout: Layout; title: string } | null>(null);

    const save = useCallback(
        async (options: SaveOptions = {}): Promise<Design | null> => {
            while (inFlight.current) {
                await inFlight.current;
            }
            const { layout, title, design, dirty } = latest.current;
            if (!layout) {
                return null;
            }
            const unchanged =
                !dirty ||
                (lastSent.current?.layout === layout &&
                    lastSent.current.title === title);
            if (design && unchanged) {
                return design;
            }
            // Creating the design is a second request, which may not survive closing the tab.
            if (options.keepalive && !design) {
                return null;
            }

            const run = (async () => {
                setSaving(true);
                try {
                    const target = await ensureDesign();
                    // Strip _html_source from pages before saving (not part of final schema)
                    const cleanLayout: Layout = {
                        ...layout,
                        pages: layout.pages.map((p) => {
                            const { _html_source, ...cleanPage } = p as any;
                            return cleanPage;
                        }),
                    };
                    const saved = await api.saveLocal(
                        target.id,
                        cleanLayout,
                        title || target.title,
                        options.keepalive,
                    );
                    lastSent.current = { layout, title };
                    actions.saved(saved, layout, title);
                    setAutosaveError(null);

                    return saved;
                } catch (error) {
                    if (options.auto) {
                        // Shown as a status, not a toast; retried on the next change.
                        setAutosaveError(
                            error instanceof ApiError
                                ? (error.details(1)[0] ?? error.message)
                                : t.saveFailed,
                        );
                    } else {
                        reportError(error, t.saveFailed);
                    }

                    return null;
                } finally {
                    setSaving(false);
                }
            })();
            inFlight.current = run;
            try {
                return await run;
            } finally {
                inFlight.current = null;
            }
        },
        [actions, ensureDesign],
    );

    const generate = useCallback(
        async (prompt: string, sides: 'single' | 'double') => {
            const { design, dirty, product, layout } = latest.current;

            if (allowance === null) {
                // Guests see the sign-up modal; nothing is sent to the AI endpoint.
                setGuestPrompt(prompt);

                return;
            }

            sessionStorage.removeItem(PENDING_PROMPT_KEY);
            setGenerating(true);
            try {
                // The server edits its stored layout, so unsaved edits are saved first (free).
                let input: Parameters<typeof api.generateAi>[0];
                if (design || dirty) {
                    const saved = dirty ? await save() : design;
                    if (!saved) {
                        return;
                    }
                    input = {
                        prompt,
                        design_id: saved.id,
                        asset_codes: assets.map((a) => a.asset_code),
                    };
                } else {
                    input = {
                        prompt,
                        product_id: product!.id,
                        sides,
                        asset_codes: assets.map((a) => a.asset_code),
                    };
                }

                const result = await api.generateAi(input);
                if (result.allowance) {
                    setAllowance(result.allowance);
                }

                console.log('🔍 AI Response:', {
                    pagesCount: result.design.layout_json.pages?.length,
                    page0Elements: result.design.layout_json.pages?.[0]?.elements?.length,
                    page0HasHtml: !!result.design.layout_json.pages?.[0]?._html_source,
                });

                // ✅ AI response already has clean elements - no extraction needed
                const parsedLayout = await parseAiHtmlLayout(result.design.layout_json);

                console.log('✅ Parsed Layout:', {
                    page0ElementsAfterParse: parsedLayout.pages?.[0]?.elements?.length,
                    page0Elements: parsedLayout.pages?.[0]?.elements,
                });

                // ✅ Apply new layout directly - no separate clear needed
                // applyAiLayout creates fresh state from scratch internally
                try {
                    console.log('📥 APPLYING NEW LAYOUT:', parsedLayout.pages?.length, 'pages');
                    console.log('  Page 0 elements:', parsedLayout.pages?.[0]?.elements?.length);
                    console.log('  Page 0 IDs:', parsedLayout.pages?.[0]?.elements?.map((e: any) => e.id));
                    actions.applyAiLayout(parsedLayout);
                    console.log('✅ applyAiLayout succeeded');
                } catch (err) {
                    console.error('❌ applyAiLayout failed:', err);
                    throw err;
                }

                try {
                    actions.attach(result.design);
                    console.log('✅ attach succeeded');
                } catch (err) {
                    console.error('❌ attach failed:', err);
                    throw err;
                }
                writeQuery({ design: result.design.id });

                if (result.usedFallback) {
                    toast.warning(t.aiFallback);
                } else {
                    toast.success(t.aiDone);
                }
            } catch (error) {
                if (error instanceof ApiError && error.status === 401) {
                    // Session ended: log in again and come back.
                    sessionStorage.setItem(PENDING_PROMPT_KEY, prompt);
                    goToAuth('login');

                    return;
                }
                if (error instanceof ApiError && error.status === 429) {
                    setAllowance((a) =>
                        a ? { ...a, used: a.limit, remaining: 0 } : a,
                    );
                }
                reportError(error, t.aiFailed);
            } finally {
                setGenerating(false);
            }
        },
        [actions, allowance, save, assets],
    );

    /** From the guest modal: keep the work (saving is free) and the prompt, then leave. */
    const continueToAuth = useCallback(
        async (via: 'register' | 'login') => {
            if (latest.current.dirty && !(await save())) {
                return;
            }
            sessionStorage.setItem(PENDING_PROMPT_KEY, guestPrompt ?? '');
            goToAuth(via);
        },
        [guestPrompt, save],
    );

    const upload = useCallback(async (file: File): Promise<Asset | null> => {
        try {
            const asset = await api.uploadAsset(file);
            setAssets((list) => [...list, asset]);

            return asset;
        } catch (error) {
            reportError(error, t.uploadFailed);

            return null;
        }
    }, []);

    const deleteAsset = useCallback(
        async (assetCode: string) => {
            try {
                await api.deleteAsset(assetCode);
                setAssets((prev) =>
                    prev.filter((a) => a.asset_code !== assetCode),
                );
                toast.success('Şəkil silindi');
            } catch (error) {
                reportError(error, 'Şəkil silinmədi');
            }
        },
        [],
    );

    return {
        products,
        assets,
        loading,
        saving,
        generating,
        allowance,
        guestModalOpen: guestPrompt !== null,
        closeGuestModal: () => setGuestPrompt(null),
        continueToAuth,
        autosaveError,
        switchProduct,
        save,
        generate,
        upload,
        deleteAsset,
    };
}
