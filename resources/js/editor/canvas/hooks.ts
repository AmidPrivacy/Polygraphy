import { useEffect, useState } from 'react';
import type { RefObject } from 'react';
import type { Layout } from '../types';

/** Container size in CSS pixels, tracked with a ResizeObserver. */
export function useElementSize(ref: RefObject<HTMLElement | null>) {
    const [size, setSize] = useState({ width: 0, height: 0 });

    useEffect(() => {
        const el = ref.current;
        if (!el) {
            return;
        }
        const observer = new ResizeObserver(([entry]) => {
            const { width, height } = entry.contentRect;
            setSize({ width: Math.floor(width), height: Math.floor(height) });
        });
        observer.observe(el);

        return () => observer.disconnect();
    }, [ref]);

    return size;
}

/** A loaded <img>, or null while loading / on error. */
export function useHtmlImage(url: string | undefined): HTMLImageElement | null {
    const [loaded, setLoaded] = useState<{
        url: string;
        image: HTMLImageElement;
    } | null>(null);

    useEffect(() => {
        if (!url) {
            return;
        }
        const image = new window.Image();
        image.onload = () => setLoaded({ url, image });
        image.src = url;

        return () => {
            image.onload = null;
        };
    }, [url]);

    return loaded && loaded.url === url ? loaded.image : null;
}

/**
 * Canvas text is measured with whatever font is ready at draw time, so load every
 * family/weight/style the page uses and bump a version when they arrive; text nodes
 * use it as a key to re-measure.
 */
export function useFontsVersion(layout: Layout | null): number {
    const [version, setVersion] = useState(0);

    const faces = new Set<string>();
    for (const page of layout?.pages ?? []) {
        for (const el of page.elements) {
            if (el.type === 'text') {
                faces.add(
                    `${el.font_style} ${el.font_weight} 16px "${el.font_family}"`,
                );
            }
        }
    }
    const key = [...faces].sort().join('|');

    useEffect(() => {
        if (!key) {
            return;
        }
        let cancelled = false;
        void Promise.all(
            key
                .split('|')
                .map((face) => document.fonts.load(face).catch(() => [])),
        ).then(() => {
            if (!cancelled) {
                setVersion((v) => v + 1);
            }
        });

        return () => {
            cancelled = true;
        };
    }, [key]);

    return version;
}
