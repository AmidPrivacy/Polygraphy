/**
 * Konva element builder: generates shape/text/image configs with:
 * - cornerRadius applied to shapes and image frames
 * - clipFunc for smooth rounded image clipping
 * - Aspect-ratio-locked image bounds
 * - Safe typography rendering (no clipping)
 */

import type Konva from 'konva';

export interface LayoutElement {
    type: 'rect' | 'text' | 'img';
    id: string;
    x: number;
    y: number;
    width: number;
    height: number;
    cornerRadius: number;
    opacity?: number;
    rotation?: number;
    // Rect specific
    fill?: string;
    stroke?: string;
    strokeWidth?: number;
    // Text specific
    text?: string;
    fontSize?: number;
    fontFamily?: string;
    fontStyle?: string;
    fontWeight?: string | number;
    color?: string;
    align?: 'left' | 'center' | 'right';
    lineHeight?: number;
    letterSpacing?: number;
    // Image specific
    assetCode?: string;
    assetUrl?: string;
    fit?: 'contain' | 'cover';
    aspectRatio?: number;
}

/**
 * Build a Konva Rect with optional rounded corners.
 */
export function buildRect(el: LayoutElement): Konva.RectConfig {
    const radius = el.cornerRadius ?? 0;
    return {
        x: el.x,
        y: el.y,
        width: el.width,
        height: el.height,
        fill: el.fill,
        stroke: el.stroke,
        strokeWidth: el.strokeWidth ?? 0,
        cornerRadius: radius > 0 ? radius : undefined,
        opacity: el.opacity ?? 1,
        rotation: el.rotation ?? 0,
    };
}

/**
 * Build a Konva Text with tight bounds and no clipping.
 */
export function buildText(el: LayoutElement): Konva.TextConfig {
    return {
        x: el.x,
        y: el.y,
        width: el.width,
        height: el.height,
        text: el.text ?? '',
        fontSize: el.fontSize ?? 12,
        fontFamily: el.fontFamily ?? 'Arial',
        fontStyle: el.fontStyle as any ?? 'normal',
        fontWeight: (el.fontWeight ?? 400) as any,
        fill: el.color ?? '#000000',
        align: el.align ?? 'left',
        lineHeight: el.lineHeight ?? 1.2,
        letterSpacing: el.letterSpacing ?? 0,
        verticalAlign: 'top',
        wrap: 'word',
        opacity: el.opacity ?? 1,
        rotation: el.rotation ?? 0,
    };
}

/**
 * Build a Konva Image with aspect-ratio lock and optional clip func for rounded corners.
 * Images are always rendered with "contain" fit by default (no distortion).
 */
export function buildImageConfig(el: LayoutElement): Konva.ImageConfig {
    const radius = el.cornerRadius ?? 0;

    const config: Konva.ImageConfig = {
        x: el.x,
        y: el.y,
        width: el.width,
        height: el.height,
        opacity: el.opacity ?? 1,
        rotation: el.rotation ?? 0,
        // If aspect ratio is known, the normalization has already locked height = width / aspectRatio
        // so no additional scaling is needed here.
    };

    // If cornerRadius > 0, apply clipFunc for smooth rounded borders.
    if (radius > 0) {
        config.clipFunc = (ctx: CanvasRenderingContext2D) => {
            ctx.beginPath();
            ctx.moveTo(radius, 0);
            ctx.lineTo(el.width - radius, 0);
            ctx.quadraticCurveTo(el.width, 0, el.width, radius);
            ctx.lineTo(el.width, el.height - radius);
            ctx.quadraticCurveTo(el.width, el.height, el.width - radius, el.height);
            ctx.lineTo(radius, el.height);
            ctx.quadraticCurveTo(0, el.height, 0, el.height - radius);
            ctx.lineTo(0, radius);
            ctx.quadraticCurveTo(0, 0, radius, 0);
            ctx.closePath();
        };
    }

    return config;
}

/**
 * Build config for a shape frame that holds an image (useful for rounded cards).
 * The frame is a rect with cornerRadius; the image inside inherits no radius.
 */
export function buildImageFrameAndImage(el: LayoutElement): {
    frame: Konva.RectConfig;
    image: Konva.ImageConfig;
} {
    const radius = el.cornerRadius ?? 0;

    return {
        frame: {
            x: el.x,
            y: el.y,
            width: el.width,
            height: el.height,
            fill: '#FFFFFF',
            cornerRadius: radius > 0 ? radius : undefined,
            stroke: 'none',
            opacity: el.opacity ?? 1,
            rotation: el.rotation ?? 0,
        },
        image: {
            x: el.x,
            y: el.y,
            width: el.width,
            height: el.height,
            opacity: el.opacity ?? 1,
            rotation: el.rotation ?? 0,
        },
    };
}
