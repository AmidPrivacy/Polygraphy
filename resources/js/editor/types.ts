// Mirrors docs/layout-json-schema.md and App\Services\Layout\LayoutSchema.

export const FONTS = [
    'Inter',
    'Montserrat',
    'Roboto',
    'Open Sans',
    'Playfair Display',
] as const;
export type FontFamily = (typeof FONTS)[number];

export const FONT_WEIGHTS = [300, 400, 500, 600, 700, 800] as const;
export type FontWeight = (typeof FONT_WEIGHTS)[number];

export const MIN_FONT_SIZE_PT = 6;
export const MAX_ELEMENTS_PER_PAGE = 60;

/** `#RRGGBB` or `#RRGGBBAA`. */
export type Hex = string;

interface BaseElement {
    id: string;
    /** mm from the trim-box top-left; negative values reach into the bleed. */
    x: number;
    y: number;
    width: number;
    height: number;
    opacity: number;
    /** Degrees clockwise around the box centre. */
    rotation: number;
}

export interface RectElement extends BaseElement {
    type: 'rect';
    fill: Hex | null;
    stroke: Hex | null;
    stroke_width_mm: number;
    radius_mm: number;
}

export interface TextElement extends BaseElement {
    type: 'text';
    text: string;
    font_family: FontFamily;
    font_size_pt: number;
    font_weight: FontWeight;
    font_style: 'normal' | 'italic';
    color: Hex;
    align: 'left' | 'center' | 'right';
    line_height: number;
    letter_spacing_mm: number;
}

export interface ImgElement extends BaseElement {
    type: 'img';
    asset_code: string;
    fit: 'contain' | 'cover';
}

export type LayoutElement = RectElement | TextElement | ImgElement;
export type ElementType = LayoutElement['type'];

/** Fields any element may be patched with (type and id never change). */
export type ElementPatch = Partial<
    Omit<RectElement, 'type' | 'id'> &
        Omit<TextElement, 'type' | 'id'> &
        Omit<ImgElement, 'type' | 'id'>
>;

export interface Page {
    side: 'front' | 'back';
    background: Hex;
    elements: LayoutElement[];
}

export interface Canvas {
    width_mm: number;
    height_mm: number;
    bleed_mm: number;
    safe_margin_mm: number;
}

export interface Layout {
    version: 1;
    unit: 'mm';
    canvas: Canvas;
    pages: Page[];
}

/** The signed-in account's AI attempts (2 after registration). */
export interface AiAllowance {
    used: number;
    limit: number;
    remaining: number;
}

export interface Design {
    id: number;
    product_id: number;
    title: string;
    layout_json: Layout;
    /** AI attempts made on this design; the allowance is per account. */
    ai_generations_used: number;
    local_saves_count: number;
    updated_at: string | null;
}

export interface Product {
    id: number;
    slug: string;
    name_az: string;
    width_mm: number;
    height_mm: number;
    bleed_mm: number;
    safe_margin_mm: number;
}

export interface Asset {
    asset_code: string;
    original_name: string;
    url: string;
    width_px: number | null;
    height_px: number | null;
}
