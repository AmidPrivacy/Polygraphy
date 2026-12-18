import { useEffect, useRef } from 'react';
import { round2 } from './geometry';
import type { LayoutElement } from './types';
import type { EditorActions } from './use-editor-state';

interface Options {
    selection: LayoutElement[];
    actions: EditorActions;
    onSave: () => void;
}

export const isTyping = (target: EventTarget | null) =>
    target instanceof HTMLElement &&
    (target.isContentEditable ||
        ['INPUT', 'TEXTAREA', 'SELECT'].includes(target.tagName));

/**
 * Ctrl+S save, Ctrl+Z / Ctrl+Shift+Z / Ctrl+Y undo/redo, Ctrl+A select all (copy and
 * paste are in useClipboard); on the
 * selection: Delete, Ctrl+D duplicate, Escape deselect, arrows nudge 0.5 mm (Shift: 5 mm).
 */
export function useShortcuts(options: Options) {
    const ref = useRef(options);
    useEffect(() => {
        ref.current = options;
    });

    useEffect(() => {
        const onKeyDown = (e: KeyboardEvent) => {
            const { selection, actions, onSave } = ref.current;
            const ids = selection.map((el) => el.id);
            const mod = e.ctrlKey || e.metaKey;
            const key = e.key.toLowerCase();

            if (mod && key === 's') {
                e.preventDefault();
                onSave();

                return;
            }
            // Leave text fields their own undo, delete and arrow keys.
            if (isTyping(e.target)) {
                return;
            }
            if (mod && (key === 'y' || (key === 'z' && e.shiftKey))) {
                e.preventDefault();
                actions.redo();
            } else if (mod && key === 'z') {
                e.preventDefault();
                actions.undo();
            } else if (mod && key === 'a') {
                e.preventDefault();
                actions.selectAll();
            } else if (selection.length === 0) {
                return;
            } else if (key === 'delete' || key === 'backspace') {
                e.preventDefault();
                actions.remove(ids);
            } else if (mod && key === 'd') {
                e.preventDefault();
                actions.duplicate(ids);
            } else if (key === 'escape') {
                actions.select(null);
            } else if (key.startsWith('arrow')) {
                e.preventDefault();
                const step = e.shiftKey ? 5 : 0.5;
                const dx =
                    key === 'arrowleft'
                        ? -step
                        : key === 'arrowright'
                          ? step
                          : 0;
                const dy =
                    key === 'arrowup' ? -step : key === 'arrowdown' ? step : 0;
                actions.updateMany(
                    selection.map((el) => ({
                        id: el.id,
                        patch: { x: round2(el.x + dx), y: round2(el.y + dy) },
                    })),
                    'nudge',
                );
            }
        };

        window.addEventListener('keydown', onKeyDown);

        return () => window.removeEventListener('keydown', onKeyDown);
    }, []);
}
