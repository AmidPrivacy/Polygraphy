import { useEffect, useRef } from 'react';
import { toast } from 'sonner';
import {
    clipboardText,
    parseElements,
    placePasted,
    serializeElements,
} from './clipboard';
import { newText, nextId } from './elements';
import { t } from './strings';
import { MAX_ELEMENTS_PER_PAGE } from './types';
import type { Asset, Canvas, LayoutElement, Page } from './types';
import type { EditorActions } from './use-editor-state';
import { isTyping } from './use-shortcuts';

interface Options {
    selection: LayoutElement[];
    page: Page | null;
    canvas: Canvas | null;
    actions: EditorActions;
    upload: (file: File) => Promise<Asset | null>;
    onAddImage: (asset: Asset) => void;
}

const IMAGE_TYPES = ['image/png', 'image/jpeg', 'image/webp'];

/**
 * Ctrl+C / Ctrl+X / Ctrl+V through the browser's clipboard events, which need no
 * permission prompt. Elements go on the clipboard as marked JSON text, so they paste
 * into other tabs and designs too. Pasting plain text adds a text element; pasting an
 * image uploads it. Text fields and selected page text keep the browser's behaviour.
 */
export function useClipboard(options: Options) {
    const ref = useRef(options);
    useEffect(() => {
        ref.current = options;
    });

    useEffect(() => {
        const leaveAlone = (e: ClipboardEvent) =>
            isTyping(e.target) ||
            isTyping(document.activeElement) ||
            Boolean(window.getSelection()?.toString());

        const copy = (e: ClipboardEvent) => {
            const { selection } = ref.current;
            if (leaveAlone(e) || selection.length === 0 || !e.clipboardData) {
                return false;
            }
            e.clipboardData.setData('text/plain', serializeElements(selection));
            e.preventDefault();

            return true;
        };

        const onCopy = (e: ClipboardEvent) => void copy(e);
        const onCut = (e: ClipboardEvent) => {
            if (copy(e)) {
                const { selection, actions } = ref.current;
                actions.remove(selection.map((el) => el.id));
            }
        };

        const onPaste = (e: ClipboardEvent) => {
            const { page, canvas, actions, upload, onAddImage } = ref.current;
            const data = e.clipboardData;
            if (leaveAlone(e) || !page || !canvas || !data) {
                return;
            }
            e.preventDefault();
            const room = MAX_ELEMENTS_PER_PAGE - page.elements.length;

            const file = [...data.files].find((f) =>
                IMAGE_TYPES.includes(f.type),
            );
            if (file) {
                if (room < 1) {
                    toast.error(t.pageFull);

                    return;
                }
                void upload(file).then((asset) => asset && onAddImage(asset));

                return;
            }

            const text = data.getData('text/plain');
            const elements = parseElements(text);
            if (elements) {
                if (elements.length > room) {
                    toast.error(t.pageFull);

                    return;
                }
                actions.paste(placePasted(elements, page, canvas));

                return;
            }

            const plain = clipboardText(text);
            if (plain) {
                if (room < 1) {
                    toast.error(t.pageFull);

                    return;
                }
                actions.add((l) => ({
                    ...newText(l.canvas, nextId(l, 'text')),
                    text: plain,
                }));
            }
        };

        document.addEventListener('copy', onCopy);
        document.addEventListener('cut', onCut);
        document.addEventListener('paste', onPaste);

        return () => {
            document.removeEventListener('copy', onCopy);
            document.removeEventListener('cut', onCut);
            document.removeEventListener('paste', onPaste);
        };
    }, []);
}
