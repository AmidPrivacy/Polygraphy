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

export interface LinearGradient {
    type: 'linear';
    angle: number;
    stops: GradientStop[];
}

export interface RadialGradient {
    type: 'radial';
    cx: number;
    cy: number;
    r: number;
    stops: GradientStop[];
}

export interface GradientStop {
    offset: number;
    color: Hex;
}

export type Fill = Hex | LinearGradient | RadialGradient | null;

export interface Shadow {
    color: Hex;
    blur: number;
    offsetX: number;
    offsetY: number;
    opacity: number;
}

export const LAYOUT_SCHEMA_VERSION = 2;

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
    text_transform?: 'none' | 'uppercase' | 'lowercase';
    color: Hex;
    align: 'left' | 'center' | 'right';
    line_height: number;
    letter_spacing_mm: number;
}

export interface ImageElement extends BaseElement {
    type: 'img';
    asset_code: string;
    fit: 'contain' | 'cover' | 'fill';
    mask_shape?: 'none' | 'rounded' | 'circle' | 'ellipse';
    focal_x?: number;
    focal_y?: number;
    zoom?: number;
    corner_radius_mm?: number;
    border_width_mm?: number;
    border_color?: Hex;
    shadow?: Shadow;
}

export type ImgElement = ImageElement;

export interface PathElement extends BaseElement {
    type: 'path';
    data: string;
    viewBox?: { width: number; height: number };
    fill: Fill;
    stroke: Hex | null;
    stroke_width_mm: number;
    line_cap?: 'butt' | 'round' | 'square';
    line_join?: 'miter' | 'round' | 'bevel';
}

export interface IconElement extends BaseElement {
    type: 'icon';
    name: string;
    size: number;
    icon_color: Hex;
    bg_shape?: 'circle' | 'square';
    bg_fill?: Hex;
    stroke_width_mm?: number;
}

export interface ChipElement extends BaseElement {
    type: 'chip';
    text: string;
    font_family: FontFamily;
    font_size_pt: number;
    font_weight: FontWeight;
    color: Hex;
    bg_fill: Hex;
    border_color?: Hex;
    border_width_mm?: number;
    corner_radius_mm: number;
    padding_x_mm: number;
    padding_y_mm: number;
}

export interface CircleElement extends BaseElement {
    type: 'circle';
    fill: Fill;
    stroke: Hex | null;
    stroke_width_mm: number;
    shadow?: Shadow;
}

export interface DividerElement extends BaseElement {
    type: 'divider';
    fill: Hex;
    shadow?: Shadow;
}

export interface GroupElement extends BaseElement {
    type: 'group';
    elements: LayoutElement[];
    layout?: 'none' | 'row' | 'column';
    gap?: number;
}

export interface QrCodeElement extends BaseElement {
    type: 'qrcode';
    value: string;
    color: Hex;
    bg_color: Hex;
}

export type LayoutElement =
    | RectElement
    | TextElement
    | ImageElement
    | PathElement
    | IconElement
    | ChipElement
    | CircleElement
    | DividerElement
    | GroupElement
    | QrCodeElement;
export type ElementType = LayoutElement['type'];

/** Fields any element may be patched with (type and id never change). */
export type ElementPatch = Partial<Omit<LayoutElement, 'type' | 'id'>>;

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
    schemaVersion: number;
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
