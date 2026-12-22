import { useMemo, useReducer } from 'react';
import type { ElementUpdate } from './align';
import { nextId, normalizeLayout } from './elements';
import { migrateDesign } from './konva-helpers';
import { MAX_ELEMENTS_PER_PAGE } from './types';
import type {
    Design,
    ElementPatch,
    Layout,
    LayoutElement,
    Page,
    Product,
} from './types';

const HISTORY_LIMIT = 100;
/** Edits with the same tag within this window form one undo step (typing, nudging). */
const COALESCE_MS = 1000;

export interface EditorState {
    product: Product | null;
    design: Design | null;
    title: string;
    layout: Layout | null;
    pageIndex: number;
    /** Selected elements on the current page, in the order they were picked. */
    selectedIds: string[];
    /** What the server has (or the blank layout of a design not created yet). */
    savedLayout: Layout | null;
    savedTitle: string;
    /** Asset code → URL map from API response for image resolution */
    assetsMap: Record<string, string> | null;
    /** Derived: layout or title differs from the saved one. Undoing back to it is clean. */
    dirty: boolean;
    past: Layout[];
    future: Layout[];
    lastTag: string | null;
    lastAt: number;
}

export type Reorder = 'forward' | 'backward' | 'front' | 'back';

export type EditorAction =
    | { type: 'load'; product: Product; design: Design | null; layout: Layout }
    | { type: 'attach'; design: Design }
    | { type: 'saved'; design: Design; savedLayout: Layout; savedTitle: string }
    | { type: 'replaceFromServer'; design: Design }
    | { type: 'clearLayout' }
    | { type: 'applyAiLayout'; layout: Layout }
    | { type: 'title'; title: string }
    | { type: 'page'; index: number }
    | { type: 'select'; ids: string[] }
    | { type: 'toggleSelect'; id: string }
    | { type: 'selectAll' }
    | {
          type: 'updateMany';
          updates: ElementUpdate[];
          tag?: string;
          at: number;
      }
    | { type: 'add'; build: (layout: Layout) => LayoutElement }
    | { type: 'remove'; ids: string[] }
    | { type: 'duplicate'; ids: string[] }
    /** Elements from the clipboard, already placed; they get new ids. */
    | { type: 'paste'; elements: LayoutElement[] }
    | { type: 'reorder'; id: string; to: Reorder }
    | { type: 'background'; color: string; at: number }
    | { type: 'addBackPage' }
    | { type: 'removeBackPage' }
    | { type: 'undo' }
    | { type: 'redo' };

export const initialEditorState: EditorState = {
    product: null,
    design: null,
    title: '',
    layout: null,
    pageIndex: 0,
    selectedIds: [],
    savedLayout: null,
    savedTitle: '',
    assetsMap: null,
    dirty: false,
    past: [],
    future: [],
    lastTag: null,
    lastAt: 0,
};

/** Push the current layout to history and apply the new one. */
function commit(
    state: EditorState,
    layout: Layout,
    tag: string | null = null,
    at = 0,
): EditorState {
    const coalesce =
        tag !== null &&
        tag === state.lastTag &&
        at - state.lastAt < COALESCE_MS;

    return {
        ...state,
        layout,
        past:
            coalesce || !state.layout
                ? state.past
                : [...state.past, state.layout].slice(-HISTORY_LIMIT),
        future: [],
        lastTag: tag,
        lastAt: at,
    };
}

function mapPage(
    layout: Layout,
    index: number,
    fn: (page: Page) => Page,
): Layout {
    return {
        ...layout,
        pages: layout.pages.map((p, i) => (i === index ? fn(p) : p)),
    };
}

/**
 * Add copies of `sources` on top of the current page with fresh ids, selected, as one
 * undo step. Nothing happens if they would not fit under the element limit.
 */
function appendCopies(
    state: EditorState,
    sources: LayoutElement[],
): EditorState {
    const layout = state.layout;
    const page = layout?.pages[state.pageIndex];
    if (
        !layout ||
        !page ||
        sources.length === 0 ||
        page.elements.length + sources.length > MAX_ELEMENTS_PER_PAGE
    ) {
        return state;
    }
    let draft = layout;
    const copies: LayoutElement[] = [];
    for (const source of sources) {
        const copy = { ...source, id: nextId(draft, source.type) };
        copies.push(copy);
        // nextId looks at the layout, so add each copy before naming the next.
        draft = mapPage(draft, state.pageIndex, (p) => ({
            ...p,
            elements: [...p.elements, copy],
        }));
    }

    return {
        ...commit(state, draft),
        selectedIds: copies.map((c) => c.id),
    };
}

/** Exported for tests; components use `useEditorState`. */
export function reducer(state: EditorState, action: EditorAction): EditorState {
    const next = apply(state, action);
    if (next === state) {
        return state;
    }

    // Undo, redo and removals can take selected elements away.
    const onPage = new Set(
        next.layout?.pages[next.pageIndex]?.elements
            .filter((e): e is LayoutElement => e !== null && e !== undefined)
            .map((e) => e.id) ?? [],
    );
    const selectedIds = next.selectedIds.every((id) => onPage.has(id))
        ? next.selectedIds
        : next.selectedIds.filter((id) => onPage.has(id));

    // Layouts are immutable, so identity tells whether anything changed since the save.
    return {
        ...next,
        selectedIds,
        dirty:
            next.layout !== next.savedLayout || next.title !== next.savedTitle,
    };
}

function apply(state: EditorState, action: EditorAction): EditorState {
    if (action.type === 'load') {
        const migratedLayout = migrateDesign(action.layout);
        // Ensure layout has canvas field (old designs might not have it)
        const layoutWithCanvas = !migratedLayout.canvas
            ? {
                  ...migratedLayout,
                  canvas: {
                      version: 1,
                      width_mm: action.product.width_mm,
                      height_mm: action.product.height_mm,
                      bleed_mm: action.product.bleed_mm ?? 2,
                      safe_margin_mm: action.product.safe_margin_mm ?? 4,
                  },
              }
            : migratedLayout;
        const layout = normalizeLayout(layoutWithCanvas);
        const title = action.design?.title ?? '';

        return {
            ...initialEditorState,
            product: action.product,
            design: action.design,
            title,
            layout,
            savedLayout: layout,
            savedTitle: title,
        };
    }

    const { layout } = state;
    if (!layout) {
        return state;
    }
    const page = layout.pages[state.pageIndex];
    const elements = page.elements;
    const index = (id: string) => elements.findIndex((e) => e.id === id);

    switch (action.type) {
        case 'attach':
            // The server created the design; its layout is not saved yet.
            return { ...state, design: action.design };

        case 'saved':
            // Edits made while the request was in flight stay unsaved.
            return {
                ...state,
                design: action.design,
                savedLayout: action.savedLayout,
                savedTitle: action.savedTitle,
            };

        case 'replaceFromServer': {
            // An AI result: undoable like any other edit, then clean (the server has it).
            const next = commit(
                state,
                normalizeLayout(action.design.layout_json),
            );

            return {
                ...next,
                design: action.design,
                savedLayout: next.layout,
                // Keep a title the user typed; otherwise take the one the server chose.
                title: state.title || action.design.title,
                savedTitle: action.design.title,
                pageIndex: Math.min(
                    state.pageIndex,
                    next.layout!.pages.length - 1,
                ),
                selectedIds: [],
            };
        }

        case 'title':
            return { ...state, title: action.title };

        case 'page':
            return { ...state, pageIndex: action.index, selectedIds: [] };

        case 'select':
            return { ...state, selectedIds: action.ids };

        case 'toggleSelect':
            return {
                ...state,
                selectedIds: state.selectedIds.includes(action.id)
                    ? state.selectedIds.filter((id) => id !== action.id)
                    : [...state.selectedIds, action.id],
            };

        case 'selectAll':
            return { ...state, selectedIds: elements.map((e) => e.id) };

        case 'updateMany': {
            const patches = new Map(
                action.updates.map((u) => [u.id, u.patch] as const),
            );
            // Skip patches that change nothing, so a click is not an undo step.
            const changes = (e: LayoutElement) => {
                const patch = patches.get(e.id);

                return (
                    patch !== undefined &&
                    Object.entries(patch).some(
                        ([k, v]) => e[k as keyof LayoutElement] !== v,
                    )
                );
            };
            if (!elements.some(changes)) {
                return state;
            }

            return commit(
                state,
                mapPage(layout, state.pageIndex, (p) => ({
                    ...p,
                    elements: p.elements.map((e) =>
                        changes(e)
                            ? ({ ...e, ...patches.get(e.id) } as LayoutElement)
                            : e,
                    ),
                })),
                action.tag
                    ? `update:${[...patches.keys()].sort().join(',')}:${action.tag}`
                    : null,
                action.at,
            );
        }

        case 'add': {
            const element = action.build(layout);

            return {
                ...commit(
                    state,
                    mapPage(layout, state.pageIndex, (p) => ({
                        ...p,
                        elements: [...p.elements, element],
                    })),
                ),
                selectedIds: [element.id],
            };
        }

        case 'remove': {
            const ids = new Set(action.ids);
            if (!elements.some((e) => ids.has(e.id))) {
                return state;
            }

            return {
                ...commit(
                    state,
                    mapPage(layout, state.pageIndex, (p) => ({
                        ...p,
                        elements: p.elements.filter((e) => !ids.has(e.id)),
                    })),
                ),
                selectedIds: [],
            };
        }

        case 'duplicate': {
            const ids = new Set(action.ids);

            return appendCopies(
                state,
                elements
                    .filter((e) => ids.has(e.id))
                    .map((e) => ({ ...e, x: e.x + 2, y: e.y + 2 })),
            );
        }

        case 'paste':
            return appendCopies(state, action.elements);

        case 'reorder': {
            const from = index(action.id);
            const to = {
                forward: Math.min(elements.length - 1, from + 1),
                backward: Math.max(0, from - 1),
                front: elements.length - 1,
                back: 0,
            }[action.to];
            if (from < 0 || from === to) {
                return state;
            }
            const reordered = [...elements];
            const [moved] = reordered.splice(from, 1);
            reordered.splice(to, 0, moved);

            return commit(
                state,
                mapPage(layout, state.pageIndex, (p) => ({
                    ...p,
                    elements: reordered,
                })),
            );
        }

        case 'background':
            return commit(
                state,
                mapPage(layout, state.pageIndex, (p) => ({
                    ...p,
                    background: action.color,
                })),
                `background:${state.pageIndex}`,
                action.at,
            );

        case 'addBackPage':
            if (layout.pages.length > 1) {
                return state;
            }

            return {
                ...commit(state, {
                    ...layout,
                    pages: [
                        ...layout.pages,
                        { side: 'back', background: '#FFFFFF', elements: [] },
                    ],
                }),
                pageIndex: 1,
                selectedIds: [],
            };

        case 'removeBackPage':
            if (layout.pages.length < 2) {
                return state;
            }

            return {
                ...commit(state, {
                    ...layout,
                    pages: layout.pages.slice(0, 1),
                }),
                pageIndex: 0,
                selectedIds: [],
            };

        case 'undo': {
            const previous = state.past.at(-1);
            if (!previous) {
                return state;
            }

            return {
                ...state,
                layout: previous,
                past: state.past.slice(0, -1),
                future: [layout, ...state.future],
                pageIndex: Math.min(state.pageIndex, previous.pages.length - 1),
                lastTag: null,
            };
        }

        case 'redo': {
            const [next, ...rest] = state.future;
            if (!next) {
                return state;
            }

            return {
                ...state,
                layout: next,
                past: [...state.past, layout],
                future: rest,
                pageIndex: Math.min(state.pageIndex, next.pages.length - 1),
                lastTag: null,
            };
        }

        case 'clearLayout': {
            console.log('🗑️ CLEARING ALL - complete reset');
            console.log('  OLD state pages:', state.layout?.pages?.length);
            console.log('  OLD page 0 elements:', state.layout?.pages?.[0]?.elements?.length);
            const newState = {
                ...initialEditorState,
                product: state.product,
                design: state.design,
            };
            console.log('  NEW state pages:', newState.layout?.pages?.length);
            return newState;
        }

        case 'applyAiLayout': {
            try {
                console.log('🔧 applyAiLayout: validating input...');
                if (!action.layout) {
                    throw new Error('No layout provided to applyAiLayout');
                }
                if (!action.layout.canvas) {
                    throw new Error('No canvas in layout');
                }
                if (!action.layout.pages || !Array.isArray(action.layout.pages)) {
                    throw new Error('No pages array in layout');
                }

                // Create completely fresh layout with ONLY new pages
                // Fix duplicate IDs: ensure each element has a unique ID
                console.log('🔧 BEFORE dedup - incoming pages:', action.layout.pages?.map((p: any, i: number) => ({
                    side: p.side,
                    elementCount: p.elements?.length,
                    ids: p.elements?.map((e: any) => e.id),
                })));

                let globalIdCounter = 0;
                const idMap = new Map<string, number>(); // Track which IDs we've seen
                let totalDuplicatesRemoved = 0;

                const freshLayout: Layout = {
                    version: action.layout.version || 1,
                    unit: action.layout.unit || 'mm',
                    canvas: action.layout.canvas,
                    pages: (action.layout.pages || []).map((page, idx) => {
                        // Safety: back page should NEVER be the same color as front
                        let bg = page.background || '#FFFFFF';
                        if (idx > 0 && action.layout.pages?.[0]?.background) {
                            const frontBg = action.layout.pages[0].background;
                            if (bg === frontBg || bg === '#2F5BFF' || bg?.match(/^#[0-9A-F]{6}$/i)) {
                                // Back page: use white if it matches front or is blue
                                bg = '#FFFFFF';
                            }
                        }

                        const pageElements = (page.elements || [])
                            .filter((el): el is LayoutElement => el !== null && el !== undefined);
                        const beforeCount = pageElements.length;
                        let pageDupsRemoved = 0;

                        const cleanedElements = pageElements.map((el) => {
                            // Ensure unique ID: if duplicate, regenerate
                            const originalId = el.id;
                            if (idMap.has(originalId)) {
                                // Duplicate ID - regenerate
                                globalIdCounter++;
                                const newId = `${originalId}_${globalIdCounter}`;
                                console.warn(`⚠️ DUPLICATE ID on page ${idx}: "${originalId}" → "${newId}"`);
                                pageDupsRemoved++;
                                totalDuplicatesRemoved++;
                                return { ...el, id: newId };
                            } else {
                                idMap.set(originalId, globalIdCounter);
                                globalIdCounter++;
                                return el;
                            }
                        });

                        console.log(`🔧 Page ${page.side}: ${beforeCount} → ${cleanedElements.length} elements (${pageDupsRemoved} dups removed)`);

                        return {
                            side: page.side,
                            background: bg,
                            elements: cleanedElements,
                        };
                    }),
                };

                console.log(`✅ DEDUP COMPLETE: ${totalDuplicatesRemoved} total duplicates removed globally`);

                console.log('🔧 applyAiLayout: normalizing...');
                const normalized = normalizeLayout(freshLayout);
                console.log('🔧 applyAiLayout: normalization complete');
            console.log('🔄 applyAiLayout INCOMING:', {
                pages: action.layout.pages?.length,
                page0els: action.layout.pages?.[0]?.elements?.length,
                page0ids: action.layout.pages?.[0]?.elements?.map((e: any) => e.id),
            });
            console.log('🔄 AFTER NORMALIZE:', {
                pages: normalized.pages.length,
                page0Elements: normalized.pages?.[0]?.elements?.length,
                page0Ids: normalized.pages?.[0]?.elements?.map((e: any) => e.id),
                page1Elements: normalized.pages?.[1]?.elements?.length,
            });

                console.log('🔧 applyAiLayout: creating fresh state...');
                // Brand new state - nothing from old layout
                const freshState: EditorState = {
                    ...initialEditorState,
                    product: state.product,
                    design: state.design,
                    layout: normalized,
                    savedLayout: normalized,
                    selectedIds: [],
                    pageIndex: 0,
                    past: [],
                    future: [],
                    lastTag: 'ai-generate',
                    lastAt: Date.now(),
                    dirty: false,
                };
                console.log('✅ applyAiLayout: SUCCESS');
                return freshState;
            } catch (error) {
                console.error('❌ applyAiLayout ERROR:', error);
                console.error('  Error message:', (error as Error).message);
                console.error('  Stack:', (error as Error).stack);
                // Return current state on error instead of crashing
                return state;
            }
        }
    }
}

export function useEditorState() {
    const [state, dispatch] = useReducer(reducer, initialEditorState);

    const actions = useMemo(
        () => ({
            load: (product: Product, design: Design | null, layout: Layout) =>
                dispatch({ type: 'load', product, design, layout }),
            attach: (design: Design) => dispatch({ type: 'attach', design }),
            saved: (design: Design, savedLayout: Layout, savedTitle: string) =>
                dispatch({ type: 'saved', design, savedLayout, savedTitle }),
            replaceFromServer: (design: Design) =>
                dispatch({ type: 'replaceFromServer', design }),
            clearLayout: () => dispatch({ type: 'clearLayout' }),
            applyAiLayout: (layout: Layout) =>
                dispatch({ type: 'applyAiLayout', layout }),
            setTitle: (title: string) => dispatch({ type: 'title', title }),
            setPage: (index: number) => dispatch({ type: 'page', index }),
            /** Select one element (or none), replacing the selection. */
            select: (id: string | null) =>
                dispatch({ type: 'select', ids: id ? [id] : [] }),
            selectMany: (ids: string[]) => dispatch({ type: 'select', ids }),
            toggleSelect: (id: string) =>
                dispatch({ type: 'toggleSelect', id }),
            selectAll: () => dispatch({ type: 'selectAll' }),
            /** `tag` merges rapid edits of the same field into one undo step. */
            update: (id: string, patch: ElementPatch, tag?: string) =>
                dispatch({
                    type: 'updateMany',
                    updates: [{ id, patch }],
                    tag,
                    at: Date.now(),
                }),
            /** Several elements in one undo step. */
            updateMany: (updates: ElementUpdate[], tag?: string) =>
                dispatch({ type: 'updateMany', updates, tag, at: Date.now() }),
            add: (build: (layout: Layout) => LayoutElement) =>
                dispatch({ type: 'add', build }),
            remove: (ids: string[]) => dispatch({ type: 'remove', ids }),
            duplicate: (ids: string[]) => dispatch({ type: 'duplicate', ids }),
            paste: (elements: LayoutElement[]) =>
                dispatch({ type: 'paste', elements }),
            reorder: (id: string, to: Reorder) =>
                dispatch({ type: 'reorder', id, to }),
            setBackground: (color: string) =>
                dispatch({ type: 'background', color, at: Date.now() }),
            addBackPage: () => dispatch({ type: 'addBackPage' }),
            removeBackPage: () => dispatch({ type: 'removeBackPage' }),
            undo: () => dispatch({ type: 'undo' }),
            redo: () => dispatch({ type: 'redo' }),
        }),
        [],
    );

    const page = state.layout?.pages[state.pageIndex] ?? null;
    const selection = useMemo(
        () =>
            state.selectedIds
                .map((id) => page?.elements.find((e) => e.id === id))
                .filter((e): e is LayoutElement => e !== undefined),
        [page, state.selectedIds],
    );
    // The element the properties panel edits: only when exactly one is selected.
    const selected = selection.length === 1 ? selection[0] : null;

    return { state, page, selection, selected, actions };
}

export type EditorActions = ReturnType<typeof useEditorState>['actions'];
