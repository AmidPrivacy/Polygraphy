import { useEffect, useRef } from 'react';
import type { Design } from './types';
import type { SaveOptions } from './use-design-sync';

/** Quiet time after the last edit before saving. */
export const AUTOSAVE_DELAY_MS = 2500;

interface Options {
    /** Unsaved changes exist. */
    dirty: boolean;
    /** Each edit makes a new layout object (or title), which restarts the countdown. */
    layout: unknown;
    title: string;
    /** Don't save now: loading, AI running, or the server would reject the layout. */
    paused: boolean;
    save: (options: SaveOptions) => Promise<Design | null>;
}

/**
 * Saves (PUT /local, no AI tokens) a moment after editing stops, and immediately
 * when the tab is hidden or closed. A failed autosave is retried after the next edit.
 */
export function useAutosave({ dirty, layout, title, paused, save }: Options) {
    useEffect(() => {
        if (!dirty || paused) {
            return;
        }
        const timer = window.setTimeout(
            () => void save({ auto: true }),
            AUTOSAVE_DELAY_MS,
        );

        return () => window.clearTimeout(timer);
    }, [dirty, layout, title, paused, save]);

    const ref = useRef({ dirty, paused, save });
    useEffect(() => {
        ref.current = { dirty, paused, save };
    });

    useEffect(() => {
        const flush = () => {
            const current = ref.current;
            if (current.dirty && !current.paused) {
                void current.save({ auto: true, keepalive: true });
            }
        };
        const onVisibility = () => {
            if (document.visibilityState === 'hidden') {
                flush();
            }
        };
        document.addEventListener('visibilitychange', onVisibility);
        // Closing the tab; the state may not read 'hidden' yet.
        window.addEventListener('pagehide', flush);

        return () => {
            document.removeEventListener('visibilitychange', onVisibility);
            window.removeEventListener('pagehide', flush);
        };
    }, []);
}
