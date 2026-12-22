import type { Fill, LinearGradient, RadialGradient, Layout, LayoutElement } from './types';
import { LAYOUT_SCHEMA_VERSION } from './types';

/** Convert mm to px (96 DPI screen). */
export const mmToPx = (mm: number): number => (mm / 25.4) * 96;

/** Convert px to mm (96 DPI screen). */
export const pxToMm = (px: number): number => (px * 25.4) / 96;

/**
 * Convert our Fill type to Konva fillLinearGradient / fillRadialGradient props.
 * Returns an object with the appropriate Konva gradient properties, or null for a solid color.
 * Explicitly null fills get no fill object returned (fillEnabled will be false in the renderer).
 */
export function toKonvaFill(
    fill: Fill | null | undefined,
    width: number,
    height: number
): {
    fill?: string;
    fillPriority?: string;
    fillLinearGradientStartPoint?: { x: number; y: number };
    fillLinearGradientEndPoint?: { x: number; y: number };
    fillLinearGradientColorStops?: number[];
    fillRadialGradientStartPoint?: { x: number; y: number };
    fillRadialGradientEndPoint?: { x: number; y: number };
    fillRadialGradientStartRadius?: number;
    fillRadialGradientEndRadius?: number;
    fillRadialGradientColorStops?: number[];
} {
    // Explicit null = NO fill (stroke only). Return empty object.
    if (fill === null) {
        return {};
    }

    // Undefined = missing, use fallback
    if (fill === undefined) {
        console.warn('Missing fill, using neutral default #C5CFEB');
        return { fill: '#C5CFEB' };
    }

    if (typeof fill === 'string') {
        return { fill };
    }

    // Check if fill is an object with type property
    if (typeof fill === 'object' && fill !== null && 'type' in fill) {
        if (fill.type === 'linear') {
            return toKonvaLinearGradient(fill as LinearGradient, width, height);
        }

        if (fill.type === 'radial') {
            return toKonvaRadialGradient(fill as RadialGradient, width, height);
        }
    }

    console.warn(`Invalid fill type or format: ${JSON.stringify(fill)}, using neutral default`);
    return { fill: '#C5CFEB' };
}

function toKonvaLinearGradient(gradient: LinearGradient, width: number, height: number) {
    // angle: 0=right, 90=down, 180=left, 270=up
    const angleRad = (gradient.angle * Math.PI) / 180;
    const diagonal = Math.sqrt(width * width + height * height);

    // Start and end points along the angle direction
    const startX = width / 2 - (diagonal / 2) * Math.cos(angleRad);
    const startY = height / 2 - (diagonal / 2) * Math.sin(angleRad);
    const endX = width / 2 + (diagonal / 2) * Math.cos(angleRad);
    const endY = height / 2 + (diagonal / 2) * Math.sin(angleRad);

    return {
        fillPriority: 'linear-gradient',
        fillLinearGradientStartPoint: { x: startX, y: startY },
        fillLinearGradientEndPoint: { x: endX, y: endY },
        fillLinearGradientColorStops: gradient.stops.flatMap((stop) => [stop.offset, stop.color]) as number[],
    };
}

function toKonvaRadialGradient(gradient: RadialGradient, width: number, height: number) {
    const centerX = gradient.cx * width;
    const centerY = gradient.cy * height;
    const endRadius = gradient.r * Math.max(width, height);

    return {
        fillPriority: 'radial-gradient',
        fillRadialGradientStartPoint: { x: centerX, y: centerY },
        fillRadialGradientEndPoint: { x: centerX, y: centerY },
        fillRadialGradientStartRadius: 0,
        fillRadialGradientEndRadius: Math.max(1, endRadius),
        fillRadialGradientColorStops: gradient.stops.flatMap((stop) => [stop.offset, stop.color]) as number[],
    };
}

/** Stroke helper: convert stroke + width to Konva props. */
export function toKonvaStroke(strokeColor: string | null, strokeWidthMm: number) {
    if (!strokeColor || strokeWidthMm <= 0) {
        return {};
    }
    return {
        stroke: strokeColor,
        strokeWidth: mmToPx(strokeWidthMm),
        strokeScaleEnabled: false,
    };
}

/** Shadow helper: convert our shadow to Konva props. */
export function toKonvaShadow(shadow?: { color: string; blur: number; offsetX: number; offsetY: number; opacity: number }) {
    if (!shadow) {
        return {};
    }
    return {
        shadowColor: shadow.color,
        shadowBlur: mmToPx(shadow.blur),
        shadowOffsetX: mmToPx(shadow.offsetX),
        shadowOffsetY: mmToPx(shadow.offsetY),
        shadowOpacity: shadow.opacity,
    };
}

/**
 * Migrate old design layouts to current schema version.
 * Called when loading a design to ensure backward compatibility.
 */
export function migrateDesign(layout: Layout): Layout {
    const currentVersion = LAYOUT_SCHEMA_VERSION;
    const schemaVersion = layout.schemaVersion ?? 1;

    if (schemaVersion >= currentVersion) {
        return layout; // Already up-to-date
    }

    let migrated = { ...layout };

    // Migration 1 → 2: Normalize background from Hex to Fill, ensure page has schemaVersion
    if (schemaVersion < 2) {
        migrated = {
            ...migrated,
            schemaVersion: 2,
            pages: migrated.pages.map((page) => ({
                ...page,
                // Convert background to Fill type if it's just a hex string
                background: typeof page.background === 'string' ? page.background : page.background,
                elements: page.elements.map((el) => normalizeElement(el)),
            })),
        };
    }

    return migrated;
}

/**
 * Normalize an element to ensure it has all required fields for the current schema.
 * This handles old elements missing new optional fields.
 */
function normalizeElement(el: LayoutElement): LayoutElement {
    // Add any missing default properties based on element type
    if (el.type === 'image' && !('corner_radius_mm' in el)) {
        return { ...el, corner_radius_mm: 0 };
    }
    if (el.type === 'circle' && !('shadow' in el)) {
        return { ...el, shadow: undefined };
    }
    if (el.type === 'divider' && !('shadow' in el)) {
        return { ...el, shadow: undefined };
    }

    return el;
}
