import type Konva from 'konva';
import { useCallback, useEffect, useMemo, useRef, useState } from 'react';
import type { RefObject } from 'react';
import { unionBox } from '../align';
import type { ElementUpdate } from '../align';
import { rotatedBounds, round2 } from '../geometry';
import {
    NO_LINES,
    SNAP_THRESHOLD_PX,
    otherBoxes,
    snapAxis,
    snapBox,
    snapTargets,
} from '../snapping';
import type { SnapLines, SpacingGuide } from '../snapping';
import type { Canvas, LayoutElement } from '../types';

interface Vector {
    x: number;
    y: number;
}

interface Options {
    canvas: Canvas;
    elements: LayoutElement[];
    selectedIds: string[];
    /** px per mm, and the trim origin in stage px. */
    scale: number;
    origin: Vector;
    transformerRef: RefObject<Konva.Transformer | null>;
}

/** What to draw while snapping: aligned lines and equal-gap measures. */
export interface SnapDisplay {
    lines: SnapLines;
    spacing: SpacingGuide[];
}

const NOTHING: SnapDisplay = { lines: NO_LINES, spacing: [] };

export interface SnapHandlers {
    move: (
        el: LayoutElement,
        node: Konva.Node,
        evt: MouseEvent | TouchEvent,
    ) => void;
    /** The moves to commit when a drag ends (once per drag, `null` after that). */
    finish: () => ElementUpdate[] | null;
}

interface Drag {
    /** The element under the pointer; it snaps, the rest follow it. */
    leader: string;
    ids: string[];
    offset: Vector;
}

/** A Group's position is its box centre (see ElementNode). */
const centre = (el: LayoutElement): Vector => ({
    x: el.x + el.width / 2,
    y: el.y + el.height / 2,
});

/**
 * Dragging one element or the whole selection, snapping by their combined bounds to
 * guides, other elements and equal spacing; resizing snaps the dragged handle.
 * Hold Alt to move freely. Konva calls these outside React's render, so they read the
 * latest values from a ref.
 */
export function useSnapping(options: Options) {
    const [display, setDisplay] = useState<SnapDisplay>(NOTHING);
    const ref = useRef(options);
    const drag = useRef<Drag | null>(null);
    useEffect(() => {
        ref.current = options;
    });

    const show = useCallback((next: SnapDisplay) => {
        // Avoid re-rendering on every mouse move when nothing changed.
        setDisplay((prev) => {
            if (sameDisplay(prev, next)) {
                return prev;
            }
            const empty =
                !next.lines.x.length &&
                !next.lines.y.length &&
                !next.spacing.length;

            return empty ? NOTHING : next;
        });
    }, []);

    const handlers = useMemo<SnapHandlers>(
        () => ({
            move: (el, node, evt) => {
                const { canvas, elements, selectedIds, scale } = ref.current;
                // Konva drags every selected node, but the others only follow the pointer;
                // place them from the leader's offset so snapping moves them all.
                if (!drag.current) {
                    drag.current = {
                        leader: el.id,
                        ids: selectedIds.includes(el.id)
                            ? selectedIds
                            : [el.id],
                        offset: { x: 0, y: 0 },
                    };
                }
                const d = drag.current;
                if (el.id !== d.leader) {
                    if (d.ids.includes(el.id)) {
                        const c = centre(el);
                        node.position({
                            x: c.x + d.offset.x,
                            y: c.y + d.offset.y,
                        });
                    }

                    return;
                }

                const c = centre(el);
                const raw = { x: node.x() - c.x, y: node.y() - c.y };
                const moving = elements.filter((e) => d.ids.includes(e.id));
                let snap = { dx: 0, dy: 0, display: NOTHING };
                if (!evt.altKey && moving.length > 0) {
                    const bounds = unionBox(moving.map(rotatedBounds));
                    const s = snapBox(
                        { ...bounds, x: bounds.x + raw.x, y: bounds.y + raw.y },
                        snapTargets(canvas, elements, d.ids),
                        SNAP_THRESHOLD_PX / scale,
                        otherBoxes(elements, d.ids),
                    );
                    snap = {
                        dx: s.dx,
                        dy: s.dy,
                        display: { lines: s.lines, spacing: s.spacing },
                    };
                }
                d.offset = { x: raw.x + snap.dx, y: raw.y + snap.dy };
                node.position({ x: c.x + d.offset.x, y: c.y + d.offset.y });

                // Followers handled before the leader this frame catch up now.
                const layer = node.getLayer();
                for (const e of moving) {
                    if (e.id !== d.leader) {
                        const ec = centre(e);
                        layer?.findOne(`#${e.id}`)?.position({
                            x: ec.x + d.offset.x,
                            y: ec.y + d.offset.y,
                        });
                    }
                }
                show(snap.display);
            },
            finish: () => {
                const d = drag.current;
                drag.current = null;
                show(NOTHING);
                if (!d) {
                    return null;
                }
                const { elements } = ref.current;

                return elements
                    .filter((e) => d.ids.includes(e.id))
                    .map((e) => ({
                        id: e.id,
                        patch: {
                            x: round2(e.x + d.offset.x),
                            y: round2(e.y + d.offset.y),
                        },
                    }));
            },
        }),
        [show],
    );

    /** Transformer anchorDragBoundFunc: positions are absolute stage px. */
    const anchorBound = useCallback(
        (_old: Vector, pos: Vector, evt: unknown): Vector => {
            const {
                canvas,
                elements,
                selectedIds,
                scale,
                origin,
                transformerRef,
            } = ref.current;
            const anchor = transformerRef.current?.getActiveAnchor() ?? '';
            const selected =
                selectedIds.length === 1
                    ? elements.find((e) => e.id === selectedIds[0])
                    : undefined;
            // Only a single, axis-aligned box has handles on its edges; never snap rotation.
            if (
                !selected ||
                selected.rotation % 90 !== 0 ||
                anchor === 'rotater' ||
                (evt as MouseEvent | undefined)?.altKey
            ) {
                show(NOTHING);

                return pos;
            }

            const targets = snapTargets(canvas, elements, selectedIds);
            const threshold = SNAP_THRESHOLD_PX / scale;
            const mm = {
                x: (pos.x - origin.x) / scale,
                y: (pos.y - origin.y) / scale,
            };
            // A side handle moves one axis; corners move both.
            const sx = /left|right/.test(anchor)
                ? snapAxis([mm.x], targets.x, threshold)
                : null;
            const sy = /top|bottom/.test(anchor)
                ? snapAxis([mm.y], targets.y, threshold)
                : null;
            // Resizing snaps to lines only; equal spacing is for moving.
            show({
                lines: { x: sx?.lines ?? [], y: sy?.lines ?? [] },
                spacing: [],
            });

            return {
                x: pos.x + (sx?.delta ?? 0) * scale,
                y: pos.y + (sy?.delta ?? 0) * scale,
            };
        },
        [show],
    );

    const clear = useCallback(() => show(NOTHING), [show]);

    return { display, handlers, anchorBound, clear };
}

function sameDisplay(a: SnapDisplay, b: SnapDisplay): boolean {
    const eq = (p: number[], q: number[]) =>
        p.length === q.length && p.every((v, i) => v === q[i]);
    const key = (g: SpacingGuide) => `${g.axis}:${g.from}:${g.to}:${g.at}`;

    return (
        eq(a.lines.x, b.lines.x) &&
        eq(a.lines.y, b.lines.y) &&
        a.spacing.map(key).join('|') === b.spacing.map(key).join('|')
    );
}
