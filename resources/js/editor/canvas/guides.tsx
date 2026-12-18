import { Group, Label, Line, Rect, Tag, Text } from 'react-konva';
import type { Box, ZoneIssue } from '../geometry';
import type { SnapLines, SpacingGuide } from '../snapping';
import type { Canvas, LayoutElement } from '../types';

export const GUIDE_COLORS = {
    bleed: '#EF4444',
    trim: '#0EA5E9',
    safe: '#22C55E',
    warning: '#F59E0B',
    error: '#DC2626',
    snap: '#EC4899',
} as const;

/** Lines stay 1 px whatever the zoom. */
const line = {
    strokeWidth: 1,
    strokeScaleEnabled: false,
    listening: false,
} as const;

/**
 * Bleed box, trim line and safe zone, drawn over the content in mm units.
 * The strip that is cut off is lightly veiled so it reads as "not on the card".
 */
export function Guides({ canvas }: { canvas: Canvas }) {
    const {
        width_mm: w,
        height_mm: h,
        bleed_mm: b,
        safe_margin_mm: s,
    } = canvas;
    const veil = { fill: 'rgba(255,255,255,0.45)', listening: false } as const;

    return (
        <Group listening={false}>
            <Rect x={-b} y={-b} width={w + 2 * b} height={b} {...veil} />
            <Rect x={-b} y={h} width={w + 2 * b} height={b} {...veil} />
            <Rect x={-b} y={0} width={b} height={h} {...veil} />
            <Rect x={w} y={0} width={b} height={h} {...veil} />

            <Rect
                x={-b}
                y={-b}
                width={w + 2 * b}
                height={h + 2 * b}
                stroke={GUIDE_COLORS.bleed}
                dash={[4, 3]}
                {...line}
            />
            <Rect
                x={0}
                y={0}
                width={w}
                height={h}
                stroke={GUIDE_COLORS.trim}
                {...line}
            />
            <Rect
                x={s}
                y={s}
                width={w - 2 * s}
                height={h - 2 * s}
                stroke={GUIDE_COLORS.safe}
                dash={[6, 4]}
                {...line}
            />
        </Group>
    );
}

/** A dashed outline around elements that cross the safe zone (amber) or bleed box (red). */
export function IssueOutlines({
    elements,
    issues,
}: {
    elements: LayoutElement[];
    issues: Map<string, ZoneIssue>;
}) {
    return (
        <Group listening={false}>
            {elements.map((el) => {
                const issue = issues.get(el.id);
                if (!issue) {
                    return null;
                }

                return (
                    <Rect
                        key={el.id}
                        x={el.x + el.width / 2}
                        y={el.y + el.height / 2}
                        offsetX={el.width / 2}
                        offsetY={el.height / 2}
                        width={el.width}
                        height={el.height}
                        rotation={el.rotation}
                        stroke={
                            issue === 'outside_bleed'
                                ? GUIDE_COLORS.error
                                : GUIDE_COLORS.warning
                        }
                        strokeWidth={2}
                        strokeScaleEnabled={false}
                        dash={[5, 3]}
                        listening={false}
                    />
                );
            })}
        </Group>
    );
}

/** Lines the dragged element is snapping to, across the whole bleed box. */
export function SnapGuides({
    canvas,
    lines,
}: {
    canvas: Canvas;
    lines: SnapLines;
}) {
    const b = canvas.bleed_mm;
    const top = -b;
    const bottom = canvas.height_mm + b;
    const left = -b;
    const right = canvas.width_mm + b;

    return (
        <Group listening={false}>
            {lines.x.map((x) => (
                <Line
                    key={`x${x}`}
                    points={[x, top, x, bottom]}
                    stroke={GUIDE_COLORS.snap}
                    {...line}
                />
            ))}
            {lines.y.map((y) => (
                <Line
                    key={`y${y}`}
                    points={[left, y, right, y]}
                    stroke={GUIDE_COLORS.snap}
                    {...line}
                />
            ))}
        </Group>
    );
}

/**
 * Equal gaps: a measure across each gap with end ticks and its size in mm.
 * Sizes are given in screen px and divided by `scale`, since this layer is in mm.
 */
export function SpacingGuides({
    guides,
    scale,
}: {
    guides: SpacingGuide[];
    scale: number;
}) {
    const tick = 4 / scale;
    const font = 10 / scale;
    const pad = 2 / scale;

    return (
        <Group listening={false}>
            {guides.map((g) => {
                const mid = (g.from + g.to) / 2;
                const horizontal = g.axis === 'x';
                const p = (along: number, across: number) =>
                    horizontal ? [along, across] : [across, along];
                const label = `${(Math.round((g.to - g.from) * 10) / 10).toString().replace('.', ',')} mm`;

                return (
                    <Group key={`${g.axis}:${g.from}:${g.to}:${g.at}`}>
                        <Line
                            points={[...p(g.from, g.at), ...p(g.to, g.at)]}
                            stroke={GUIDE_COLORS.snap}
                            {...line}
                        />
                        <Line
                            points={[
                                ...p(g.from, g.at - tick),
                                ...p(g.from, g.at + tick),
                            ]}
                            stroke={GUIDE_COLORS.snap}
                            {...line}
                        />
                        <Line
                            points={[
                                ...p(g.to, g.at - tick),
                                ...p(g.to, g.at + tick),
                            ]}
                            stroke={GUIDE_COLORS.snap}
                            {...line}
                        />
                        <Label
                            x={horizontal ? mid : g.at + tick + pad}
                            y={horizontal ? g.at - tick - pad : mid}
                            listening={false}
                        >
                            <Tag
                                fill={GUIDE_COLORS.snap}
                                cornerRadius={2 / scale}
                                // Centred over a horizontal measure, beside a vertical one.
                                pointerDirection={horizontal ? 'down' : 'left'}
                                pointerWidth={0}
                                pointerHeight={0}
                            />
                            <Text
                                text={label}
                                fontSize={font}
                                padding={pad}
                                fill="#FFFFFF"
                            />
                        </Label>
                    </Group>
                );
            })}
        </Group>
    );
}

/** The rubber-band selection rectangle. */
export function MarqueeBox({ box }: { box: Box | null }) {
    if (!box) {
        return null;
    }

    return (
        <Rect
            {...box}
            fill="rgba(37, 99, 235, 0.08)"
            stroke={GUIDE_COLORS.trim}
            {...line}
        />
    );
}
