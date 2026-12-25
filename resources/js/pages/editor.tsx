import { Head, usePage } from "@inertiajs/react";
import {
    Suspense,
    lazy,
    useEffect,
    useMemo,
    useRef,
    useState,
    useSyncExternalStore,
} from "react";
import { Spinner } from "@/components/ui/spinner";
import { newIcon, newImage, newRect, newText, nextId } from "@/editor/elements";
import { zoneIssue } from "@/editor/geometry";
import type { ZoneIssue } from "@/editor/geometry";
import { AiPanel } from "@/editor/panels/ai-panel";
import { EditorHeader } from "@/editor/panels/editor-header";
import { GuestAiDialog } from "@/editor/panels/guest-ai-dialog";
import { InsertPanel } from "@/editor/panels/insert-panel";
import { IssuesPanel } from "@/editor/panels/issues-panel";
import { GuideLegend, PageTabs } from "@/editor/panels/page-bar";
import { PropertiesPanel } from "@/editor/panels/properties-panel";
import { t } from "@/editor/strings";
import { MAX_ELEMENTS_PER_PAGE } from "@/editor/types";
import type { Asset } from "@/editor/types";
import { useAutosave } from "@/editor/use-autosave";
import { useClipboard } from "@/editor/use-clipboard";
import { useDesignSync } from "@/editor/use-design-sync";
import { useEditorState } from "@/editor/use-editor-state";
import { useShortcuts } from "@/editor/use-shortcuts";
import type { User } from "@/types/auth";
import { HtmlPreview } from "@/editor/canvas/html-preview";

// Konva needs a real <canvas>: load it in the browser only (never during SSR).
const EditorCanvas = lazy(() => import("@/editor/canvas/editor-canvas"));
const useIsClient = () =>
    useSyncExternalStore(
        () => () => {},
        () => true,
        () => false,
    );

export default function Editor() {
    const [showEditMode, setShowEditMode] = useState(false);
    const isClient = useIsClient();
    const { state, page, selection, actions } = useEditorState();
    const { auth } = usePage<{ auth: { user: User | null } }>().props;
    const sync = useDesignSync(
        state,
        actions,
        auth.user
            ? {
                  used: auth.user.ai_generations_used ?? 0,
                  limit: auth.user.ai_generations_limit ?? 2,
                  remaining: Math.max(
                      0,
                      (auth.user.ai_generations_limit ?? 2) -
                          (auth.user.ai_generations_used ?? 0),
                  ),
              }
            : null,
    );
    const textInputRef = useRef<HTMLTextAreaElement>(null);
    const { layout, product, design } = state;

    // 🔍 DEBUG: Verify state
    console.log('[EDITOR STATE]', {
        hasLayout: !!layout,
        hasCanvas: !!layout?.canvas,
        hasPage: !!page,
        pageElements: page?.elements?.length,
        layoutPages: layout?.pages?.length,
    });

    useShortcuts({ selection, actions, onSave: () => void sync.save() });
    useClipboard({
        selection,
        page,
        canvas: layout?.canvas ?? null,
        actions,
        upload: sync.upload,
        onAddImage: (asset) =>
            actions.add((l) => newImage(l.canvas, nextId(l, "img"), asset)),
    });

    // Warn before leaving with unsaved changes (not when leaving via the header,
    // which saves first or has already asked).
    const leaving = useRef(false);
    useEffect(() => {
        if (!state.dirty) {
            return;
        }
        const onBeforeUnload = (e: BeforeUnloadEvent) => {
            if (!leaving.current) {
                e.preventDefault();
            }
        };
        window.addEventListener("beforeunload", onBeforeUnload);

        return () => window.removeEventListener("beforeunload", onBeforeUnload);
    }, [state.dirty]);

    const assetsByCode = useMemo(
        () => new Map(sync.assets.map((a) => [a.asset_code, a])),
        [sync.assets],
    );

    const issues = useMemo(() => {
        const map = new Map<string, ZoneIssue>();
        if (layout && layout.canvas && page) {
            for (const el of page.elements) {
                const issue = zoneIssue(el, layout.canvas);
                if (issue) {
                    map.set(el.id, issue);
                }
            }
        }

        return map;
    }, [layout, page]);

    // The server refuses layouts with elements outside the bleed box (any page).
    const hasBleedErrors = useMemo(
        () =>
            (layout?.canvas && layout?.pages.some((p) =>
                p.elements.some(
                    (el) => zoneIssue(el, layout.canvas) === "outside_bleed",
                ),
            )) ?? false,
        [layout],
    );

    useAutosave({
        dirty: state.dirty,
        layout: state.layout,
        title: state.title,
        paused: sync.loading || sync.generating,
        save: sync.save,
    });

    if (!layout || !page || !product) {
        return (
            <div className="flex h-dvh items-center justify-center gap-2 text-sm text-muted-foreground">
                <Head title={t.pageTitle} />
                {sync.loading && <Spinner />}
                {sync.loading ? t.loading : t.loadFailed}
            </div>
        );
    }

    const canAdd = page.elements.length < MAX_ELEMENTS_PER_PAGE;
    const addImage = (asset: Asset) =>
        actions.add((l) => newImage(l.canvas, nextId(l, "img"), asset));
    const editText = (id: string) => {
        actions.select(id);
        // The textarea mounts with the selection; focus it on the next frame.
        requestAnimationFrame(() => textInputRef.current?.select());
    };

    return (
        <div className="flex h-dvh flex-col bg-background text-foreground">
            <Head title={state.title || t.pageTitle} />

            <EditorHeader
                products={sync.products}
                product={product}
                title={state.title}
                hasDesign={design !== null}
                dirty={state.dirty}
                saving={sync.saving}
                autosaveBlocked={hasBleedErrors}
                autosaveError={sync.autosaveError}
                canUndo={state.past.length > 0}
                canRedo={state.future.length > 0}
                onProduct={sync.switchProduct}
                onTitle={actions.setTitle}
                onUndo={actions.undo}
                onRedo={actions.redo}
                onSave={() => void sync.save()}
                user={auth.user ? { name: auth.user.name } : null}
                allowance={sync.allowance}
                authHref={(via) =>
                    `/editor/continue?via=${via}&return=${encodeURIComponent(window.location.pathname + window.location.search)}`
                }
                onNavigate={(href) =>
                    void (async () => {
                        // Saving is free; afterwards the design reopens from /editor?design=…
                        if (
                            state.dirty &&
                            !(await sync.save()) &&
                            !window.confirm(t.leaveUnsavedConfirm)
                        ) {
                            return;
                        }
                        leaving.current = true;
                        // Login/register links come back here: point them at the saved design.
                        const url = new URL(href, window.location.origin);
                        if (url.pathname === "/editor/continue") {
                            url.searchParams.set(
                                "return",
                                window.location.pathname +
                                    window.location.search,
                            );
                        }
                        window.location.assign(url.toString());
                    })()
                }
            />

            <div className="flex min-h-0 flex-1">
                <aside className="w-72 shrink-0 overflow-y-auto border-r border-border">
                    <AiPanel
                        // Reset the sides choice when another product or design is opened.
                        key={design?.id ?? `new-${product.id}`}
                        design={design}
                        allowance={sync.allowance}
                        pageCount={layout?.pages.length ?? 2}
                        dirty={state.dirty}
                        generating={sync.generating}
                        onGenerate={(prompt, sides) =>
                            void sync.generate(prompt, sides)
                        }
                    />
                    {layout && (
                    <InsertPanel
                        assets={sync.assets}
                        canAdd={canAdd}
                        onAddText={() =>
                            actions.add((l) =>
                                newText(l.canvas, nextId(l, "text")),
                            )
                        }
                        onAddRect={() =>
                            actions.add((l) =>
                                newRect(l.canvas, nextId(l, "rect")),
                            )
                        }
                        onAddIcon={(name) =>
                            actions.add((l) =>
                                newIcon(l.canvas, nextId(l, "icon"), name),
                            )
                        }
                        onAddImage={addImage}
                        onUpload={sync.upload}
                        onDelete={sync.deleteAsset}
                    />
                    )}
                    <IssuesPanel
                        elements={page.elements}
                        issues={issues}
                        onSelect={actions.select}
                    />
                </aside>

                <main className="relative flex min-w-0 flex-1 flex-col bg-muted">
                    {layout && (
                    <div className="flex items-center justify-between gap-4 px-4 py-2">
                        <div className="flex items-center gap-4">
                            <PageTabs
                                pages={layout.pages}
                                pageIndex={state.pageIndex}
                                onPage={actions.setPage}
                                onAddBack={actions.addBackPage}
                                onRemoveBack={actions.removeBackPage}
                            />
                        </div>
                        <GuideLegend />
                    </div>
                    )}
                    <div className="relative flex min-h-0 flex-1 gap-4 overflow-hidden">
                        {sync.loading && (
                            <div className="absolute inset-0 flex items-center justify-center gap-2 bg-background/60 text-sm z-50">
                                <Spinner /> Loading design...
                            </div>
                        )}
                        {isClient && (
                            <Suspense fallback={null}>
                                {/* Konva editor on the left */}
                                <div className="relative min-h-0 flex-1">
                                    {page && (
                                        <>
                                            {console.log('🎨 Konva rendering:', {
                                                currentPage: state.pageIndex,
                                                pageElements: page.elements?.length,
                                                pageBackground: page.background,
                                            })}
                                            <EditorCanvas
                                                layout={layout}
                                                page={page}
                                                selectedIds={state.selectedIds}
                                                assets={assetsByCode}
                                                issues={issues}
                                                onSelect={actions.selectMany}
                                                onToggle={actions.toggleSelect}
                                                onChange={actions.updateMany}
                                                onEditText={editText}
                                            />
                                        </>
                                    )}
                                </div>

                                {/* HTML live preview on the right */}
                                {(page as any)._html_source && (
                                    <div className="relative min-h-0 w-96 border-l border-border bg-white overflow-hidden">
                                        <HtmlPreview
                                            htmlSource={(page as any)._html_source}
                                            canvasWidthMm={layout.canvas.width_mm}
                                            canvasHeightMm={layout.canvas.height_mm}
                                            assets={assetsByCode}
                                            pageElements={page.elements}
                                        />
                                    </div>
                                )}
                            </Suspense>
                        )}
                        {sync.generating && (
                            <div className="absolute inset-0 flex items-center justify-center gap-2 bg-background/60 text-sm">
                                <Spinner /> {t.aiGenerating}
                            </div>
                        )}
                    </div>
                </main>

                <aside className="w-72 shrink-0 overflow-y-auto border-l border-border">
                    {layout && (
                    <PropertiesPanel
                        page={page}
                        selection={selection}
                        canvas={layout.canvas}
                        assets={sync.assets}
                        actions={actions}
                        textInputRef={textInputRef}
                    />
                    )}
                </aside>
            </div>

            <GuestAiDialog
                open={sync.guestModalOpen}
                onClose={sync.closeGuestModal}
                onContinue={sync.continueToAuth}
            />
        </div>
    );
}
