import { round2 } from './geometry';
import { LAYOUT_SCHEMA_VERSION } from './types';
import type {
    Asset,
    Canvas,
    ElementType,
    IconElement,
    ImgElement,
    Layout,
    LayoutElement,
    Product,
    RectElement,
    TextElement,
} from './types';

export function canvasOf(product: Product): Canvas {
    return {
        width_mm: product.width_mm,
        height_mm: product.height_mm,
        bleed_mm: product.bleed_mm,
        safe_margin_mm: product.safe_margin_mm,
    };
}

/** Same as App\Services\Layout\LayoutFactory::blank(). */
export function blankLayout(product: Product, pageCount: 1 | 2): Layout {
    const sides = (['front', 'back'] as const).slice(0, pageCount);

    return {
        version: 1,
        unit: 'mm',
        schemaVersion: LAYOUT_SCHEMA_VERSION,
        canvas: canvasOf(product),
        pages: sides.map((side) => ({
            side,
            background: '#FFFFFF',
            elements: [],
        })),
    };
}

/** Fill in the schema's defaults for optional fields, so the editor can rely on them. */
export function normalizeLayout(layout: Layout): Layout {
    return {
        ...layout,
        pages: layout.pages.map((page) => ({
            ...page,
            elements: page.elements.map((el): LayoutElement => {
                const base = {
                    ...el,
                    opacity: el.opacity ?? 1,
                    rotation: el.rotation ?? 0,
                };

                switch (base.type) {
                    case 'rect':
                        return {
                            ...base,
                            fill: base.fill ?? null,
                            stroke: base.stroke ?? null,
                            stroke_width_mm: base.stroke_width_mm ?? 0,
                            radius_mm: base.radius_mm ?? 0,
                        };
                    case 'text':
                        return {
                            ...base,
                            font_weight: base.font_weight ?? 400,
                            font_style: base.font_style ?? 'normal',
                            align: base.align ?? 'left',
                            line_height: base.line_height ?? 1.2,
                            letter_spacing_mm: base.letter_spacing_mm ?? 0,
                        };
                    case 'img':
                        return { ...base, fit: base.fit ?? 'contain' };
                    case 'path':
                        return base as LayoutElement;
                    case 'circle':
                        return base as LayoutElement;
                    case 'divider':
                        return base as LayoutElement;
                    case 'icon':
                        return base as LayoutElement;
                    case 'chip':
                        return base as LayoutElement;
                    case 'qrcode':
                        return base as LayoutElement;
                    case 'group':
                        return base as LayoutElement;
                    default:
                        // Convert truly unknown types (e.g., "shape") to "rect"
                        return {
                            ...base,
                            type: 'rect',
                            fill: base.fill ?? null,
                            stroke: base.stroke ?? null,
                            stroke_width_mm: base.stroke_width_mm ?? 0,
                            radius_mm: base.radius_mm ?? 0,
                        } as LayoutElement;
                }
            }).filter((e): e is LayoutElement => e !== undefined),
        })),
    };
}

/** `${type}_${n}`, unique across all pages (the validator requires it). */
export function nextId(layout: Layout, type: ElementType): string {
    const prefix = type === 'img' ? 'image' : type;
    let max = 0;

    for (const page of layout.pages) {
        for (const el of page.elements) {
            const match = new RegExp(`^${prefix}_(\\d+)$`).exec(el.id);
            if (match) {
                max = Math.max(max, Number(match[1]));
            }
        }
    }

    return `${prefix}_${max + 1}`;
}

/** The safe zone: where new text and images are placed. */
function safeBox(canvas: Canvas) {
    const m = canvas.safe_margin_mm;

    return {
        x: m,
        y: m,
        width: canvas.width_mm - 2 * m,
        height: canvas.height_mm - 2 * m,
    };
}

const isSmall = (canvas: Canvas) => canvas.height_mm <= 100;

export function newText(canvas: Canvas, id: string): TextElement {
    const safe = safeBox(canvas);
    const size = isSmall(canvas) ? 12 : 28;

    return {
        id,
        type: 'text',
        x: safe.x,
        y: safe.y,
        width: round2(safe.width),
        height: round2(Math.min(safe.height, size * 0.5)),
        text: 'Mətninizi yazın',
        font_family: 'Montserrat',
        font_size_pt: size,
        font_weight: 700,
        font_style: 'normal',
        color: '#1A1A1A',
        align: 'left',
        line_height: 1.2,
        letter_spacing_mm: 0,
        opacity: 1,
        rotation: 0,
    };
}

export function newRect(canvas: Canvas, id: string): RectElement {
    const safe = safeBox(canvas);
    const size = round2(Math.min(safe.width, safe.height) * 0.4);

    return {
        id,
        type: 'rect',
        x: round2(safe.x + (safe.width - size) / 2),
        y: round2(safe.y + (safe.height - size) / 2),
        width: size,
        height: size,
        fill: '#0F2A4A',
        stroke: null,
        stroke_width_mm: 0,
        radius_mm: 0,
        opacity: 1,
        rotation: 0,
    };
}

/** Sized to the image's aspect ratio, at most 40 % of the safe zone, centred. */
export function newImage(canvas: Canvas, id: string, asset: Asset): ImgElement {
    const safe = safeBox(canvas);
    const ratio =
        asset.width_px && asset.height_px
            ? asset.width_px / asset.height_px
            : 1;
    const maxW = safe.width * 0.4;
    const maxH = safe.height * 0.4;
    const width = Math.min(maxW, maxH * ratio);
    const height = width / ratio;

    return {
        id,
        type: 'img',
        x: round2(safe.x + (safe.width - width) / 2),
        y: round2(safe.y + (safe.height - height) / 2),
        width: round2(width),
        height: round2(height),
        asset_code: asset.asset_code,
        fit: 'contain',
        opacity: 1,
        rotation: 0,
    };
}

/** Icon element: 5×5mm square box with circular background. */
export function newIcon(canvas: Canvas, id: string, name: string): IconElement {
    const safe = safeBox(canvas);

    return {
        id,
        type: 'icon',
        x: round2(safe.x),
        y: round2(safe.y),
        width: 5,
        height: 5,
        name,
        size: 3,
        icon_color: '#FFFFFF',
        bg_fill: '#0F1B3D',
        opacity: 1,
        rotation: 0,
    };
}
