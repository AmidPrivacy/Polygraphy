import type Konva from 'konva';
import { useEffect, useRef, useState } from 'react';
import type { RefObject } from 'react';
import { rotatedBounds } from '../geometry';
import type { Box } from '../geometry';
import type { LayoutElement } from '../types';

interface Vector {
    x: number;
    y: number;
}

interface Options {
    stageRef: RefObject<Konva.Stage | null>;
    elements: LayoutElement[];
    /** Stage px → mm from the trim origin. */
    toMm: (p: Vector) => Vector;
    /** `ids` is null for a plain click (no rectangle drawn). */
    onFinish: (ids: string[] | null, additive: boolean) => void;
}

/** Below this many screen px of movement, a press on the background is a click. */
const CLICK_PX = 3;

const intersects = (a: Box, b: Box) =>
    a.x < b.x + b.width &&
    b.x < a.x + a.width &&
    a.y < b.y + b.height &&
    b.y < a.y + a.height;

/** Rubber-band selection: drag on the background to select every element it touches. */
export function useMarquee(options: Options) {
    const ref = useRef(options);
    useEffect(() => {
        ref.current = options;
    });
    const [press, setPress] = useState<{
        start: Vector;
        additive: boolean;
    } | null>(null);
    const [current, setCurrent] = useState<Vector | null>(null);

    useEffect(() => {
        if (!press) {
            return;
        }
        const pointer = (e: MouseEvent) => {
            const stage = ref.current.stageRef.current;
            stage?.setPointersPositions(e);

            return stage?.getPointerPosition() ?? press.start;
        };
        const onMove = (e: MouseEvent) => setCurrent(pointer(e));
        const onUp = (e: MouseEvent) => {
            const end = pointer(e);
            const { elements, toMm, onFinish } = ref.current;
            setPress(null);
            setCurrent(null);
            if (
                Math.abs(end.x - press.start.x) < CLICK_PX &&
                Math.abs(end.y - press.start.y) < CLICK_PX
            ) {
                onFinish(null, press.additive);

                return;
            }
            const box = boxOf(toMm(press.start), toMm(end));
            onFinish(
                elements
                    .filter((el) => intersects(rotatedBounds(el), box))
                    .map((el) => el.id),
                press.additive,
            );
        };
        // On the window, so releasing outside the canvas still ends the selection.
        window.addEventListener('mousemove', onMove);
        window.addEventListener('mouseup', onUp);

        return () => {
            window.removeEventListener('mousemove', onMove);
            window.removeEventListener('mouseup', onUp);
        };
    }, [press]);

    return {
        /** Call on a mouse press on the background. */
        start: (at: Vector, additive: boolean) => {
            setPress({ start: at, additive });
            setCurrent(at);
        },
        /** The rectangle being drawn, in mm. */
        box:
            press && current
                ? boxOf(options.toMm(press.start), options.toMm(current))
                : null,
    };
}

function boxOf(a: Vector, b: Vector): Box {
    return {
        x: Math.min(a.x, b.x),
        y: Math.min(a.y, b.y),
        width: Math.abs(a.x - b.x),
        height: Math.abs(a.y - b.y),
    };
}
