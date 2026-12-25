import React from 'react';
import type { KonvaEventObject } from 'konva/lib/Node';
import { Circle, Group, Image as KonvaImage, Path, Rect, Text } from 'react-konva';
import { PT_TO_MM } from '../geometry';
import { mmToPx, toKonvaFill, toKonvaStroke } from '../konva-helpers';
import type {
    ChipElement,
    ImgElement,
    LayoutElement,
    Page,
    PathElement,
    RectElement,
    TextElement,
} from '../types';
import { GUIDE_COLORS } from './guides';
import type { SnapHandlers } from './use-snapping';

interface Props {
    el: LayoutElement;
    page: Page;
    image: HTMLImageElement | null;
    url?: string;
    /** `additive`: Shift, Ctrl or Cmd was held. */
    onPress: (id: string, additive: boolean) => void;
    onClick: (id: string, additive: boolean) => void;
    onDragEnd: () => void;
    onEditText: (id: string) => void;
    snap: SnapHandlers;
    /** Outline it: one of several selected (the transformer frames them all). */
    outlined: boolean;
}

const isAdditive = (e: MouseEvent | TouchEvent) =>
    e.shiftKey || e.ctrlKey || e.metaKey;

/**
 * One layout element. Units are millimetres: the parent layer is scaled to px.
 * The group's origin is the box centre, so rotation pivots there as in the schema.
 * Moves and transforms are committed by the canvas, so a selection changes as one step.
 */
export function ElementNode({
    el,
    page,
    image,
    url,
    onPress,
    onClick,
    onDragEnd,
    onEditText,
    snap,
    outlined,
}: Props) {
    const press = (e: KonvaEventObject<MouseEvent | TouchEvent>) =>
        onPress(el.id, isAdditive(e.evt));
    // Konva fires no click after a drag.
    const click = (e: KonvaEventObject<MouseEvent | TouchEvent>) =>
        onClick(el.id, isAdditive(e.evt));

    return (
        <Group
            id={el.id}
            name="element"
            x={el.x + el.width / 2}
            y={el.y + el.height / 2}
            offsetX={el.width / 2}
            offsetY={el.height / 2}
            rotation={el.rotation}
            opacity={el.opacity}
            draggable
            onMouseDown={press}
            onTouchStart={press}
            onClick={click}
            onTap={click}
            onDblClick={() => el.type === 'text' && onEditText(el.id)}
            onDblTap={() => el.type === 'text' && onEditText(el.id)}
            onDragMove={(e) => snap.move(el, e.currentTarget, e.evt)}
            onDragEnd={onDragEnd}
        >
            {/* Whole box is clickable, even where the content is transparent. */}
            <Rect width={el.width} height={el.height} fill="rgba(0,0,0,0)" />
            {el.type === 'rect' && <RectContent el={el} page={page} onPress={press} onEditText={onEditText} />}
            {el.type === 'text' && <TextContent el={el} />}
            {el.type === 'path' && <PathContent el={el} page={page} onPress={press} onEditText={onEditText} />}
            {el.type === 'circle' && <CircleContent el={el} page={page} onPress={press} onEditText={onEditText} />}
            {el.type === 'divider' && <DividerContent el={el} page={page} onPress={press} onEditText={onEditText} />}
            {el.type === 'img' && <ImageContent el={el} image={image} url={url} />}
            {el.type === 'icon' && <IconContent el={el} />}
            {el.type === 'chip' && <ChipContent el={el as ChipElement} page={page} onPress={press} onEditText={onEditText} />}
            {outlined && (
                <Rect
                    width={el.width}
                    height={el.height}
                    stroke={GUIDE_COLORS.trim}
                    strokeWidth={1}
                    strokeScaleEnabled={false}
                    listening={false}
                />
            )}
        </Group>
    );
}

// Helper: Find and edit text inside a shape
function findAndEditTextInShape(
    el: LayoutElement,
    page: Page,
    onPress: (e: KonvaEventObject<MouseEvent | TouchEvent>) => void,
    onEditText: (id: string) => void,
    isAdditive: boolean = false,
) {
    const tolerance = 2;
    const textInside = page.elements.find(e =>
        e.type === 'text' &&
        e.x >= el.x - tolerance &&
        e.y >= el.y - tolerance &&
        e.x + e.width <= el.x + el.width + tolerance &&
        e.y + e.height <= el.y + el.height + tolerance
    );
    if (textInside) {
        onEditText(textInside.id);
    }
}

function RectContent({
    el,
    page,
    onPress,
    onEditText,
}: {
    el: RectElement;
    page: Page;
    onPress: (e: KonvaEventObject<MouseEvent | TouchEvent>) => void;
    onEditText: (id: string) => void;
}) {
    const hasStroke = el.stroke !== null && el.stroke_width_mm > 0;
    const fillProps = toKonvaFill(el.fill, el.width, el.height);

    // Debug: log radial gradient setup
    if (typeof el.fill === 'object' && el.fill !== null && 'type' in el.fill && (el.fill as any).type === 'radial') {
        console.log(`[RECT] ${el.id}: radial gradient input:`, { fill: el.fill, width: el.width, height: el.height });
        console.log(`[RECT] ${el.id}: Konva props:`, fillProps);
    }

    return (
        <Rect
            width={el.width}
            height={el.height}
            fillEnabled={el.fill !== null}
            stroke={el.stroke ?? undefined}
            strokeWidth={el.stroke_width_mm}
            strokeEnabled={hasStroke}
            cornerRadius={Math.min(el.radius_mm, el.width / 2, el.height / 2)}
            listening={true}
            onClick={() => findAndEditTextInShape(el, page, onPress, onEditText)}
            {...fillProps}
        />
    );
}

function TextContent({ el }: { el: TextElement }) {
    // Layer coords are in mm. Convert font_size_pt → mm (layer will scale to px via stage scale).
    // Konva fontSize in mm context: (pt * mm/pt) = mm, then layer scale multiplies by (px/mm)
    const isNameElement = el.id.toLowerCase().includes('name');
    const minFontPt = isNameElement ? 9 : 5; // names min 9pt, others min 5pt
    let fontSizePt = el.font_size_pt;
    let fontSizeMm = fontSizePt * PT_TO_MM; // pt → mm
    const letterSpacingMm = el.letter_spacing_mm; // already mm
    let widthMm = el.width; // already mm (layer coords)
    let heightMm = el.height; // already mm (layer coords)

    // Auto-fit for single-line text: estimate text width and shrink font if needed
    const isSingleLine = !el.text.includes('\n');
    if (isSingleLine) {
        // Estimate text width: char_width ≈ 0.5 * font_size
        const charWidthMm = fontSizeMm * 0.5;
        const estimatedWidth = el.text.length * charWidthMm + letterSpacingMm * Math.max(0, el.text.length - 1);

        // If text overflows: shrink font to fit (down to minFontPt)
        if (estimatedWidth > widthMm) {
            const scale = widthMm / estimatedWidth;
            fontSizePt = Math.max(minFontPt, fontSizePt * scale * 0.95); // 0.95 for safety margin
            fontSizeMm = fontSizePt * PT_TO_MM;
        }
    } else {
        // Multi-line text: allow wrapping, grow height to fit all lines
        // Estimate lines: (text.length / avg_chars_per_line)
        const linesCount = el.text.split('\n').length;
        const lineHeightMm = fontSizeMm * el.line_height;
        const estimatedHeightMm = linesCount * lineHeightMm;

        // Grow height if estimated height exceeds box height
        if (estimatedHeightMm > heightMm) {
            heightMm = estimatedHeightMm;
        }
    }

    // Apply textTransform if specified
    let displayText = el.text;
    if (el.text_transform === 'uppercase') {
        displayText = el.text.toLocaleUpperCase('az');
    } else if (el.text_transform === 'lowercase') {
        displayText = el.text.toLocaleLowerCase('az');
    }

    // 🔍 DEBUG: Log text rendering in mm (layer coordinates)
    if (el.id.includes('name') || el.id.includes('title') || el.id.includes('role')) {
        console.log(`[TEXT] ${el.id}:`, {
            text: displayText.substring(0, 30),
            stored_mm: { x: el.x, y: el.y, width: widthMm, height: heightMm, font_size_pt: el.font_size_pt },
            converted_mm: { fontSizeMm, letterSpacingMm },
            konva_attrs: { width: widthMm, height: heightMm, fontSize: fontSizeMm, letterSpacing: letterSpacingMm, align: el.align, weight: el.font_weight },
        });
    }

    return (
        <Text
            width={widthMm}
            text={displayText}
            fontFamily={el.font_family}
            fontSize={fontSizeMm}
            fontStyle={`${el.font_style === 'italic' ? 'italic ' : ''}${el.font_weight}`}
            fill={el.color}
            align={el.align}
            lineHeight={el.line_height}
            letterSpacing={letterSpacingMm}
            wrap="word"
            verticalAlign="top"
            listening={false}
        />
    );
}

function ImageContent({
    el,
    image,
    url,
}: {
    el: ImgElement;
    image: HTMLImageElement | null;
    url?: string;
}) {
    // Load image from URL if not preloaded
    const [loadedImage, setLoadedImage] = React.useState<HTMLImageElement | null>(image);

    React.useEffect(() => {
        console.log(`[IMAGE LOAD] ${el.id} (${el.asset_code}): url=${url ? url.substring(0, 80) + '...' : 'NO_URL'}, preloaded=${image ? 'YES' : 'NO'}`);

        if (image) {
            setLoadedImage(image);
            console.log(`[IMAGE LOAD] ${el.id}: Using preloaded image`);
            return;
        }

        if (!url) {
            console.warn(`[IMAGE LOAD] ${el.id}: No URL provided, cannot load`);
            setLoadedImage(null);
            return;
        }

        const img = new Image();
        img.crossOrigin = 'anonymous';
        img.onload = () => {
            setLoadedImage(img);
            console.log(`✅ Image loaded: ${el.asset_code}`, {
                url: url.substring(0, 100),
                naturalWidth: img.naturalWidth,
                naturalHeight: img.naturalHeight,
                displaySize: { width: el.width, height: el.height },
            });
        };
        img.onerror = (event) => {
            console.error(`❌ Failed to load image: ${el.asset_code}`, {
                url: url.substring(0, 100),
                errorEvent: event,
            });
            setLoadedImage(null);
        };

        // Set src AFTER handlers so they're guaranteed to catch the event
        img.src = url;
    }, [image, url, el.asset_code, el.id, el.width, el.height]);
    const borderWidthPx = mmToPx(el.border_width_mm ?? 0);
    const cornerRadiusPx = mmToPx(el.corner_radius_mm ?? 0);
    const focalX = el.focal_x ?? 0.5;
    const focalY = el.focal_y ?? 0.5;
    const zoom = el.zoom ?? 1;
    const fit = el.fit || 'cover';
    const maskShape = el.mask_shape ?? 'none';

    // 🔍 DEBUG: Log image rendering details
    if (el.id.includes('img_') || el.id.includes('photo_') || el.id.includes('logo_')) {
        console.log(`[IMAGE RENDER] ${el.id}:`, {
            asset_code: el.asset_code,
            url: url ? (url.length > 100 ? url.substring(0, 100) + '...' : url) : 'NO URL',
            loadedImage: loadedImage ? { w: loadedImage.naturalWidth, h: loadedImage.naturalHeight } : 'NOT LOADED',
            frame_mm: { x: el.x, y: el.y, width: el.width, height: el.height },
            frame_px: { width: mmToPx(el.width), height: mmToPx(el.height) },
            fit,
        });
    }

    if (!loadedImage) {
        return (
            <>
                <Rect
                    width={el.width}
                    height={el.height}
                    fill="#E5E7EB"
                    stroke="#D1D5DB"
                    strokeWidth={1}
                    strokeScaleEnabled={false}
                    cornerRadius={cornerRadiusPx}
                    listening={false}
                />
                {borderWidthPx > 0 && (
                    <Rect
                        width={el.width}
                        height={el.height}
                        stroke={el.border_color || '#FFFFFF'}
                        strokeWidth={borderWidthPx}
                        strokeScaleEnabled={false}
                        cornerRadius={cornerRadiusPx}
                        listening={false}
                    />
                )}
            </>
        );
    }

    const iw = loadedImage?.naturalWidth || el.width;
    const ih = loadedImage?.naturalHeight || el.height;

    // Helper to render image with optional mask
    const renderImageInMask = (imageSrc: JSX.Element) => {
        if (maskShape === 'none') {
            return imageSrc;
        }

        // For masked images, wrap in a Group with clipFunc
        const clipFunc = (ctx: CanvasRenderingContext2D) => {
            const w = el.width;
            const h = el.height;

            if (maskShape === 'circle' || maskShape === 'ellipse') {
                ctx.beginPath();
                const radiusX = w / 2;
                const radiusY = maskShape === 'circle' ? w / 2 : h / 2;
                ctx.ellipse(w / 2, h / 2, radiusX, radiusY, 0, 0, Math.PI * 2);
                ctx.closePath();
            } else if (maskShape === 'rounded') {
                const radius = cornerRadiusPx;
                ctx.beginPath();
                ctx.moveTo(radius, 0);
                ctx.lineTo(w - radius, 0);
                ctx.quadraticCurveTo(w, 0, w, radius);
                ctx.lineTo(w, h - radius);
                ctx.quadraticCurveTo(w, h, w - radius, h);
                ctx.lineTo(radius, h);
                ctx.quadraticCurveTo(0, h, 0, h - radius);
                ctx.lineTo(0, radius);
                ctx.quadraticCurveTo(0, 0, radius, 0);
                ctx.closePath();
            }
        };

        return (
            <Group clipFunc={clipFunc}>
                {imageSrc}
                {borderWidthPx > 0 && renderMaskBorder()}
            </Group>
        );
    };

    // Helper to render border following the mask shape
    const renderMaskBorder = () => {
        const w = el.width;
        const h = el.height;
        const borderColor = el.border_color || '#FFFFFF';

        if (maskShape === 'circle') {
            return (
                <Circle
                    radius={w / 2}
                    x={w / 2}
                    y={h / 2}
                    stroke={borderColor}
                    strokeWidth={borderWidthPx}
                    strokeScaleEnabled={false}
                    listening={false}
                    fill="transparent"
                />
            );
        } else if (maskShape === 'ellipse') {
            // Konva doesn't have Ellipse, use a Path
            const radiusX = w / 2;
            const radiusY = h / 2;
            const pathData = `M${w / 2},0 Q${w},0 ${w},${h / 2} Q${w},${h} ${w / 2},${h} Q0,${h} 0,${h / 2} Q0,0 ${w / 2},0`;
            return (
                <Path
                    data={pathData}
                    stroke={borderColor}
                    strokeWidth={borderWidthPx}
                    strokeScaleEnabled={false}
                    listening={false}
                    fill="transparent"
                />
            );
        } else if (maskShape === 'rounded') {
            return (
                <Rect
                    width={w}
                    height={h}
                    stroke={borderColor}
                    strokeWidth={borderWidthPx}
                    strokeScaleEnabled={false}
                    cornerRadius={cornerRadiusPx}
                    listening={false}
                    fill="transparent"
                />
            );
        }
    };

    if (fit === 'cover') {
        // Apply zoom and focal point
        const baseScale = Math.max(el.width / iw, el.height / ih);
        const scale = baseScale / zoom;
        const cropW = el.width / scale;
        const cropH = el.height / scale;
        const cropX = Math.max(0, Math.min(iw - cropW, focalX * iw - cropW / 2));
        const cropY = Math.max(0, Math.min(ih - cropH, focalY * ih - cropH / 2));

        const image = (
            <KonvaImage
                image={loadedImage}
                width={el.width}
                height={el.height}
                cornerRadius={maskShape === 'none' ? cornerRadiusPx : 0}
                crop={{ x: cropX, y: cropY, width: cropW, height: cropH }}
                listening={false}
                shadowColor={el.shadow?.color || undefined}
                shadowBlur={el.shadow ? mmToPx(el.shadow.blur) : 0}
                shadowOffset={el.shadow ? { x: mmToPx(el.shadow.offsetX), y: mmToPx(el.shadow.offsetY) } : undefined}
                shadowOpacity={el.shadow?.opacity}
            />
        );

        return maskShape === 'none' ? (
            <>
                {image}
                {borderWidthPx > 0 && (
                    <Rect
                        width={el.width}
                        height={el.height}
                        stroke={el.border_color || '#FFFFFF'}
                        strokeWidth={borderWidthPx}
                        strokeScaleEnabled={false}
                        cornerRadius={cornerRadiusPx}
                        listening={false}
                        fill="transparent"
                    />
                )}
            </>
        ) : (
            renderImageInMask(image)
        );
    }

    if (fit === 'contain') {
        const scale = Math.min(el.width / iw, el.height / ih);
        const w = iw * scale;
        const h = ih * scale;

        const image = (
            <KonvaImage
                image={loadedImage}
                x={(el.width - w) / 2}
                y={(el.height - h) / 2}
                width={w}
                height={h}
                cornerRadius={maskShape === 'none' ? cornerRadiusPx : 0}
                listening={false}
                shadowColor={el.shadow?.color || undefined}
                shadowBlur={el.shadow ? mmToPx(el.shadow.blur) : 0}
                shadowOffset={el.shadow ? { x: mmToPx(el.shadow.offsetX), y: mmToPx(el.shadow.offsetY) } : undefined}
                shadowOpacity={el.shadow?.opacity}
            />
        );

        return maskShape === 'none' ? (
            <>
                {image}
                {borderWidthPx > 0 && (
                    <Rect
                        width={el.width}
                        height={el.height}
                        stroke={el.border_color || '#FFFFFF'}
                        strokeWidth={borderWidthPx}
                        strokeScaleEnabled={false}
                        cornerRadius={cornerRadiusPx}
                        listening={false}
                        fill="transparent"
                    />
                )}
            </>
        ) : (
            renderImageInMask(image)
        );
    }

    // fill: stretch to frame
    const fillImage = (
        <KonvaImage
            image={loadedImage}
            width={el.width}
            height={el.height}
            cornerRadius={maskShape === 'none' ? cornerRadiusPx : 0}
            listening={false}
            shadowColor={el.shadow?.color || undefined}
            shadowBlur={el.shadow ? mmToPx(el.shadow.blur) : 0}
            shadowOffset={el.shadow ? { x: mmToPx(el.shadow.offsetX), y: mmToPx(el.shadow.offsetY) } : undefined}
            shadowOpacity={el.shadow?.opacity}
        />
    );

    return maskShape === 'none' ? (
        <>
            {fillImage}
            {borderWidthPx > 0 && (
                <Rect
                    width={el.width}
                    height={el.height}
                    stroke={el.border_color || '#FFFFFF'}
                    strokeWidth={borderWidthPx}
                    strokeScaleEnabled={false}
                    cornerRadius={cornerRadiusPx}
                    listening={false}
                    fill="transparent"
                />
            )}
        </>
    ) : (
        renderImageInMask(fillImage)
    );
}

function CircleContent({
    el,
    page,
    onPress,
    onEditText,
}: {
    el: any;
    page: Page;
    onPress: (e: KonvaEventObject<MouseEvent | TouchEvent>) => void;
    onEditText: (id: string) => void;
}) {
    const hasStroke = el.stroke !== null && (el.stroke_width_mm ?? 0) > 0;
    const strokeWidthPx = mmToPx(el.stroke_width_mm ?? 0);
    const radius = (el.width ?? 20) / 2;

    // Handle Fill type (solid, linear, radial gradients)
    const fillProps = toKonvaFill(el.fill, el.width, el.height);

    return (
        <>
            <Circle
                x={radius}
                y={radius}
                radius={radius}
                {...fillProps}
                stroke={hasStroke ? el.stroke : undefined}
                strokeWidth={hasStroke ? strokeWidthPx : 0}
                strokeScaleEnabled={false}
                shadowColor={el.shadow?.color}
                shadowBlur={el.shadow ? mmToPx(el.shadow.blur) : 0}
                shadowOffset={el.shadow ? { x: mmToPx(el.shadow.offsetX), y: mmToPx(el.shadow.offsetY) } : undefined}
                shadowOpacity={el.shadow?.opacity}
                listening={true}
                onClick={() => findAndEditTextInShape(el, page, onPress, onEditText)}
            />
        </>
    );
}

function DividerContent({
    el,
    page,
    onPress,
    onEditText,
}: {
    el: any;
    page: Page;
    onPress: (e: KonvaEventObject<MouseEvent | TouchEvent>) => void;
    onEditText: (id: string) => void;
}) {
    const hasStroke = el.stroke !== null && (el.stroke_width_mm ?? 0) > 0;
    const strokeWidthPx = mmToPx(el.stroke_width_mm ?? 0);
    const fillProps = toKonvaFill(el.fill, el.width, el.height);

    return (
        <Rect
            width={el.width}
            height={el.height}
            {...fillProps}
            stroke={hasStroke ? el.stroke : undefined}
            strokeWidth={hasStroke ? strokeWidthPx : 1}
            strokeScaleEnabled={false}
            shadowColor={el.shadow?.color}
            shadowBlur={el.shadow ? mmToPx(el.shadow.blur) : 0}
            shadowOffset={el.shadow ? { x: mmToPx(el.shadow.offsetX), y: mmToPx(el.shadow.offsetY) } : undefined}
            shadowOpacity={el.shadow?.opacity}
            listening={true}
            onClick={() => findAndEditTextInShape(el, page, onPress, onEditText)}
        />
    );
}

function PathContent({
    el,
    page,
    onPress,
    onEditText,
}: {
    el: PathElement;
    page: Page;
    onPress: (e: KonvaEventObject<MouseEvent | TouchEvent>) => void;
    onEditText: (id: string) => void;
}) {
    if (!el.data) {
        console.warn(`[PATH] ${el.id}: NO DATA`);
        return null;
    }

    const viewBox = el.viewBox || { width: el.width, height: el.height };
    const scaleX = el.width / viewBox.width;
    const scaleY = el.height / viewBox.height;

    const fillProps = toKonvaFill(el.fill, viewBox.width, viewBox.height);
    const strokeWidthPx = mmToPx(el.stroke_width_mm ?? 0);
    const isStrokeOnly = el.fill === null;
    const hitStrokeWidth = isStrokeOnly ? Math.max(10, strokeWidthPx) : strokeWidthPx;

    // 🔍 DEBUG: Log path rendering
    if (el.id.includes('wave') || el.id.includes('corner_line')) {
        console.log(`[PATH] ${el.id}:`, {
            x_mm: el.x,
            y_mm: el.y,
            width_mm: el.width,
            height_mm: el.height,
            data_len: el.data.length,
            viewBox,
            scale: { x: scaleX, y: scaleY },
            fill: fillProps,
            stroke: el.stroke,
            strokeWidth_px: strokeWidthPx,
            isStrokeOnly,
        });
    }

    return (
        <Path
            data={el.data}
            scaleX={scaleX}
            scaleY={scaleY}
            fillEnabled={el.fill !== null}
            {...fillProps}
            stroke={el.stroke || undefined}
            strokeWidth={strokeWidthPx}
            strokeScaleEnabled={false}
            hitStrokeWidth={hitStrokeWidth}
            lineCap={el.line_cap || 'butt'}
            lineJoin={el.line_join || 'miter'}
            listening={true}
            onClick={() => findAndEditTextInShape(el, page, onPress, onEditText)}
        />
    );
}

function IconContent({ el }: { el: LayoutElement }) {
    if (el.type !== 'icon') return null;

    // Render icon as: circle background + simplified icon shapes
    const size = el.size ?? 10; // mm diameter
    const bgFill = el.bg_fill ?? '#0F1B3D';
    const iconColor = el.icon_color ?? '#FFFFFF';
    const radius = size / 2;

    // Log icon rendering with detailed position and sizing
    const scale = window.__konvaScale ?? 1; // from EditorCanvas debug
    const xPx = (el.x ?? 0) * scale;
    const yPx = (el.y ?? 0) * scale;
    const radiusPx = radius * scale;
    console.log(`[ICON] ${el.id}: name=${el.name}, size=${size}mm (radius=${radius}mm), pos=(${el.x},${el.y})mm, pxPos=(${xPx.toFixed(1)},${yPx.toFixed(1)})px, radiusPx=${radiusPx.toFixed(1)}, bounds=(x:${(el.x ?? 0)}-${(el.x ?? 0) + size}, y:${(el.y ?? 0)}-${(el.y ?? 0) + size})mm, bg=${bgFill}, color=${iconColor}`);

    // Render circle background + icon shapes for common types
    return (
        <Group>
            {/* Background circle */}
            <Circle
                x={radius}
                y={radius}
                radius={radius}
                fill={bgFill}
                listening={false}
            />
            {/* Icon shapes - simplified geometry for each icon type */}
            {el.type === 'icon' && el.name === 'phone' && (
                <Rect
                    x={radius * 0.5}
                    y={radius * 0.3}
                    width={radius}
                    height={radius * 1.4}
                    stroke={iconColor}
                    strokeWidth={0.5}
                    fill="none"
                    cornerRadius={0.3}
                    listening={false}
                />
            )}
            {el.type === 'icon' && el.name === 'mail' && (
                <>
                    <Rect
                        x={radius * 0.3}
                        y={radius * 0.5}
                        width={radius * 1.4}
                        height={radius * 1}
                        stroke={iconColor}
                        strokeWidth={0.5}
                        fill="none"
                        listening={false}
                    />
                    <Path
                        data={`M${radius * 0.3} ${radius * 0.5} L${radius} ${radius * 1.3} L${radius * 1.7} ${radius * 0.5}`}
                        stroke={iconColor}
                        strokeWidth={0.5}
                        fill="none"
                        listening={false}
                    />
                </>
            )}
            {el.type === 'icon' && el.name === 'globe' && (
                <>
                    <Circle
                        x={radius}
                        y={radius}
                        radius={radius * 0.7}
                        stroke={iconColor}
                        strokeWidth={0.5}
                        fill="none"
                        listening={false}
                    />
                    <Path
                        data={`M${radius * 0.3} ${radius} L${radius * 1.7} ${radius}`}
                        stroke={iconColor}
                        strokeWidth={0.5}
                        fill="none"
                        listening={false}
                    />
                </>
            )}
            {el.type === 'icon' && el.name === 'map-pin' && (
                <>
                    <Circle
                        x={radius}
                        y={radius * 0.7}
                        radius={radius * 0.5}
                        stroke={iconColor}
                        strokeWidth={0.5}
                        fill="none"
                        listening={false}
                    />
                    <Path
                        data={`M${radius} ${radius * 1.2} L${radius} ${radius * 1.8}`}
                        stroke={iconColor}
                        strokeWidth={0.5}
                        fill="none"
                        listening={false}
                    />
                </>
            )}
        </Group>
    );
}

function ChipContent({
    el,
    page,
    onPress,
    onEditText,
}: {
    el: ChipElement;
    page: Page;
    onPress: (e: KonvaEventObject<MouseEvent | TouchEvent>) => void;
    onEditText: (id: string) => void;
}) {
    const paddingX = el.padding_x_mm ?? 1.2; // mm padding X
    const paddingY = el.padding_y_mm ?? 0.6; // mm padding Y
    const minFontPt = 5;
    const [fontSizePt, setFontSizePt] = React.useState(el.font_size_pt);
    const [chipWidth, setChipWidth] = React.useState(el.width);
    const [chipHeight, setChipHeight] = React.useState(el.height);
    const fontSizeMm = fontSizePt * PT_TO_MM;

    // Measure real text width and height using Konva after fonts load
    React.useEffect(() => {
        const measureAndFit = async () => {
            // Wait for fonts to load
            if (typeof document !== 'undefined' && (document as any).fonts?.ready) {
                try {
                    await (document as any).fonts.ready;
                } catch (e) {
                    console.debug('Font loading failed:', e);
                }
            }

            // Create temporary Konva text to measure
            try {
                const konva = await import('konva/lib/index.js').then(m => m.default);
                const tempText = new konva.Text({
                    text: el.text,
                    fontFamily: el.font_family ?? 'Inter',
                    fontSize: fontSizeMm,
                    fontStyle: String(el.font_weight === 600 ? 'bold' : 'normal'),
                    letterSpacing: 0,
                });
                const textWidth = tempText.width();
                const textHeight = tempText.height();
                const requiredWidth = textWidth + paddingX * 2;
                const requiredHeight = textHeight + paddingY * 2;

                // Auto-fit width if text overflows
                if (requiredWidth > el.width) {
                    // Try to grow chip (max ~82mm safe zone)
                    if (requiredWidth < 82) {
                        setChipWidth(requiredWidth);
                    } else {
                        // Must shrink font
                        const newFontPt = Math.max(minFontPt, el.font_size_pt * ((el.width - paddingX * 2) / textWidth));
                        setFontSizePt(newFontPt);
                    }
                }

                // Auto-fit height if text overflows (accounting for padding)
                if (requiredHeight > el.height) {
                    setChipHeight(Math.max(el.height, requiredHeight));
                }
            } catch (e) {
                console.debug('Could not measure text with Konva:', e);
            }
        };

        measureAndFit();
    }, [el.text, fontSizeMm, el.font_family, el.font_weight, el.width, el.height, paddingX, paddingY]);

    const cornerRadiusMm = el.corner_radius_mm ?? 2;
    const borderColor = el.border_color ?? '#999999';
    const borderWidth = 1;

    return (
        <Group>
            {/* Background rounded rectangle */}
            <Rect
                width={chipWidth}
                height={chipHeight}
                fill={el.bg_fill ?? '#F5F5F5'}
                stroke={borderColor}
                strokeWidth={borderWidth}
                cornerRadius={cornerRadiusMm}
                strokeScaleEnabled={false}
                listening={true}
                onClick={() => {
                    // For chip, edit the chip's own text directly
                    onEditText(el.id);
                }}
            />
            {/* Chip text centered with proper padding */}
            <Text
                x={paddingX}
                y={paddingY}
                width={chipWidth - paddingX * 2}
                height={chipHeight - paddingY * 2}
                text={el.text}
                fontSize={fontSizeMm}
                fontFamily={el.font_family ?? 'Inter'}
                fontStyle={el.font_weight === 600 ? 'bold' : 'normal'}
                fill={el.color ?? '#000000'}
                align="center"
                verticalAlign="middle"
                listening={false}
                strokeScaleEnabled={false}
            />
        </Group>
    );
}
