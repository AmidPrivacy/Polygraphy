import { PT_TO_MM } from '@/editor/geometry';
import type { Layout, LayoutElement, Page } from '@/editor/types';
import { cn } from '@/lib/utils';

const SIDE: Record<Page['side'], string> = { front: 'Ön üz', back: 'Arxa üz' };

/**
 * Read-only drawing of a layout (units are mm, as in the editor): one SVG per side with
 * the trim and safe-zone lines. `highlight` outlines elements in amber; images show as
 * a labelled box because customer uploads aren't served to admin pages.
 */
export function LayoutPreview({
    layout,
    highlight = new Set(),
    className,
}: {
    layout: Layout;
    highlight?: Set<string>;
    className?: string;
}) {
    return (
        <div className={cn('grid gap-4 sm:grid-cols-2', className)}>
            {layout.pages.map((page, i) => (
                <figure key={page.side} className="space-y-1.5">
                    <PageSvg
                        layout={layout}
                        page={page}
                        pageIndex={i}
                        highlight={highlight}
                    />
                    <figcaption className="text-xs text-muted-foreground">
                        {SIDE[page.side]}
                    </figcaption>
                </figure>
            ))}
        </div>
    );
}

/** Key for `highlight`: elements are identified per page. */
export const elementKey = (pageIndex: number, id: string) =>
    `${pageIndex}:${id}`;

function PageSvg({
    layout,
    page,
    pageIndex,
    highlight,
}: {
    layout: Layout;
    page: Page;
    pageIndex: number;
    highlight: Set<string>;
}) {
    const {
        width_mm: w,
        height_mm: h,
        bleed_mm: b,
        safe_margin_mm: s,
    } = layout.canvas;
    const guide = {
        fill: 'none',
        strokeWidth: 1,
        vectorEffect: 'non-scaling-stroke' as const,
    };

    return (
        <svg
            viewBox={`${-b} ${-b} ${w + 2 * b} ${h + 2 * b}`}
            className="w-full rounded-sm shadow-sm ring-1 ring-border"
            role="img"
            aria-label={SIDE[page.side]}
        >
            <rect
                x={-b}
                y={-b}
                width={w + 2 * b}
                height={h + 2 * b}
                fill={page.background}
            />
            {page.elements.map((el) => (
                <Element
                    key={el.id}
                    el={el}
                    highlighted={highlight.has(elementKey(pageIndex, el.id))}
                />
            ))}
            <rect
                x={0}
                y={0}
                width={w}
                height={h}
                stroke="#2563EB"
                {...guide}
            />
            <rect
                x={s}
                y={s}
                width={w - 2 * s}
                height={h - 2 * s}
                stroke="#16A34A"
                strokeDasharray="4 3"
                {...guide}
            />
        </svg>
    );
}

function Element({
    el,
    highlighted,
}: {
    el: LayoutElement;
    highlighted: boolean;
}) {
    const cx = el.x + el.width / 2;
    const cy = el.y + el.height / 2;

    return (
        <g
            transform={`rotate(${el.rotation ?? 0} ${cx} ${cy})`}
            opacity={el.opacity ?? 1}
        >
            {el.type === 'rect' && (
                <rect
                    x={el.x}
                    y={el.y}
                    width={el.width}
                    height={el.height}
                    rx={el.radius_mm ?? 0}
                    fill={el.fill ?? 'none'}
                    stroke={el.stroke ?? 'none'}
                    strokeWidth={el.stroke_width_mm ?? 0}
                />
            )}
            {el.type === 'text' && (
                <foreignObject
                    x={el.x}
                    y={el.y}
                    width={el.width}
                    height={el.height}
                    overflow="visible"
                >
                    <div
                        style={{
                            // Inside the SVG, 1 CSS px is 1 mm of the viewBox.
                            fontFamily: `'${el.font_family}', sans-serif`,
                            fontSize: `${el.font_size_pt * PT_TO_MM}px`,
                            fontWeight: el.font_weight ?? 400,
                            fontStyle: el.font_style ?? 'normal',
                            color: el.color,
                            textAlign: el.align ?? 'left',
                            lineHeight: el.line_height ?? 1.2,
                            letterSpacing: `${el.letter_spacing_mm ?? 0}px`,
                            whiteSpace: 'pre-wrap',
                            overflowWrap: 'break-word',
                        }}
                    >
                        {el.text}
                    </div>
                </foreignObject>
            )}
            {el.type === 'img' && (
                <g>
                    <rect
                        x={el.x}
                        y={el.y}
                        width={el.width}
                        height={el.height}
                        fill="rgba(148,163,184,0.25)"
                        stroke="#94A3B8"
                        strokeDasharray="3 2"
                        strokeWidth={1}
                        vectorEffect="non-scaling-stroke"
                    />
                    <text
                        x={cx}
                        y={cy}
                        textAnchor="middle"
                        dominantBaseline="middle"
                        fontSize={Math.min(el.height / 4, 3)}
                        fill="#64748B"
                    >
                        şəkil
                    </text>
                </g>
            )}
            {highlighted && (
                <rect
                    x={el.x - 0.5}
                    y={el.y - 0.5}
                    width={el.width + 1}
                    height={el.height + 1}
                    fill="none"
                    stroke="#F59E0B"
                    strokeWidth={2}
                    vectorEffect="non-scaling-stroke"
                />
            )}
        </g>
    );
}
