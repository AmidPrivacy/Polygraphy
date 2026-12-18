import type { KonvaEventObject } from 'konva/lib/Node';
import { Circle, Group, Image as KonvaImage, Path, Rect, Text } from 'react-konva';
import { PT_TO_MM } from '../geometry';
import { mmToPx, toKonvaFill, toKonvaStroke } from '../konva-helpers';
import type {
    ImgElement,
    LayoutElement,
    PathElement,
    RectElement,
    TextElement,
} from '../types';
import { GUIDE_COLORS } from './guides';
import type { SnapHandlers } from './use-snapping';

interface Props {
    el: LayoutElement;
    image: HTMLImageElement | null;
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
    image,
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
            {el.type === 'rect' && <RectContent el={el} />}
            {el.type === 'text' && <TextContent el={el} />}
            {el.type === 'path' && <PathContent el={el} />}
            {el.type === 'circle' && <CircleContent el={el} />}
            {el.type === 'divider' && <DividerContent el={el} />}
            {(el.type === 'img' || el.type === 'image') && <ImageContent el={el} image={image} />}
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

function RectContent({ el }: { el: RectElement }) {
    const hasStroke = el.stroke !== null && el.stroke_width_mm > 0;

    return (
        <Rect
            width={el.width}
            height={el.height}
            fill={el.fill ?? undefined}
            fillEnabled={el.fill !== null}
            stroke={el.stroke ?? undefined}
            strokeWidth={el.stroke_width_mm}
            strokeEnabled={hasStroke}
            cornerRadius={Math.min(el.radius_mm, el.width / 2, el.height / 2)}
            listening={false}
        />
    );
}

function TextContent({ el }: { el: TextElement }) {
    console.log('=== TextContent render ===', {
        id: el.id,
        text: el.text,
        fontFamily: el.font_family,
        fontSize: el.font_size_pt * PT_TO_MM,
        color: el.color,
    });

    return (
        <Text
            width={el.width}
            text={el.text}
            fontFamily={el.font_family}
            fontSize={el.font_size_pt * PT_TO_MM}
            fontStyle={`${el.font_style === 'italic' ? 'italic ' : ''}${el.font_weight}`}
            fill={el.color}
            align={el.align}
            lineHeight={el.line_height}
            letterSpacing={el.letter_spacing_mm}
            wrap="word"
            listening={false}
        />
    );
}

function ImageContent({
    el,
    image,
}: {
    el: ImgElement;
    image: HTMLImageElement | null;
}) {
    // Parse stroke properties for border frame
    const hasStroke = el.stroke !== null && (el.stroke_width_mm ?? 0) > 0;
    const strokeWidthPx = ((el.stroke_width_mm ?? 0) / 25.4) * 96; // mm to px at 96dpi

    if (!image) {
        return (
            <>
                <Rect
                    width={el.width}
                    height={el.height}
                    fill="#E5E7EB"
                    stroke="#9CA3AF"
                    strokeWidth={1}
                    strokeScaleEnabled={false}
                    dash={[4, 4]}
                    listening={false}
                />
                {hasStroke && (
                    <Rect
                        width={el.width}
                        height={el.height}
                        stroke={el.stroke}
                        strokeWidth={strokeWidthPx}
                        strokeScaleEnabled={false}
                        listening={false}
                    />
                )}
            </>
        );
    }

    const iw = image.naturalWidth;
    const ih = image.naturalHeight;

    if (el.fit === 'cover') {
        const scale = Math.max(el.width / iw, el.height / ih);
        const cropW = el.width / scale;
        const cropH = el.height / scale;

        return (
            <>
                <KonvaImage
                    image={image}
                    width={el.width}
                    height={el.height}
                    crop={{
                        x: (iw - cropW) / 2,
                        y: (ih - cropH) / 2,
                        width: cropW,
                        height: cropH,
                    }}
                    listening={false}
                />
                {hasStroke && (
                    <Rect
                        width={el.width}
                        height={el.height}
                        stroke={el.stroke}
                        strokeWidth={strokeWidthPx}
                        strokeScaleEnabled={false}
                        listening={false}
                    />
                )}
            </>
        );
    }

    const scale = Math.min(el.width / iw, el.height / ih);
    const w = iw * scale;
    const h = ih * scale;

    return (
        <>
            <KonvaImage
                image={image}
                x={(el.width - w) / 2}
                y={(el.height - h) / 2}
                width={w}
                height={h}
                listening={false}
            />
            {hasStroke && (
                <Rect
                    width={el.width}
                    height={el.height}
                    stroke={el.stroke}
                    strokeWidth={strokeWidthPx}
                    strokeScaleEnabled={false}
                    listening={false}
                />
            )}
        </>
    );
}

function CircleContent({ el }: { el: any }) {
    const hasStroke = el.stroke !== null && (el.stroke_width_mm ?? 0) > 0;
    const strokeWidthPx = ((el.stroke_width_mm ?? 0) / 25.4) * 96;
    const radius = (el.width ?? 20) / 2; // Use width as diameter

    return (
        <>
            <Circle
                x={radius}
                y={radius}
                radius={radius}
                fill={el.fill || 'transparent'}
                stroke={hasStroke ? el.stroke : undefined}
                strokeWidth={hasStroke ? strokeWidthPx : 0}
                strokeScaleEnabled={false}
                listening={false}
            />
        </>
    );
}

function DividerContent({ el }: { el: any }) {
    const hasStroke = el.stroke !== null && (el.stroke_width_mm ?? 0) > 0;
    const strokeWidthPx = ((el.stroke_width_mm ?? 0) / 25.4) * 96;

    return (
        <Rect
            width={el.width}
            height={el.height}
            fill={el.fill || 'transparent'}
            stroke={hasStroke ? el.stroke : undefined}
            strokeWidth={hasStroke ? strokeWidthPx : 1}
            strokeScaleEnabled={false}
            listening={false}
        />
    );
}

function PathContent({ el }: { el: PathElement }) {
    if (!el.data) return null;

    const viewBox = el.viewBox || { width: el.width, height: el.height };
    const scaleX = el.width / viewBox.width;
    const scaleY = el.height / viewBox.height;

    const fillProps = toKonvaFill(el.fill, viewBox.width, viewBox.height);
    const strokeWidthPx = mmToPx(el.stroke_width_mm ?? 0);
    const isStrokeOnly = !el.fill || el.fill === null;
    const hitStrokeWidth = isStrokeOnly ? Math.max(10, strokeWidthPx) : strokeWidthPx;

    return (
        <Path
            data={el.data}
            scaleX={scaleX}
            scaleY={scaleY}
            {...fillProps}
            stroke={el.stroke || undefined}
            strokeWidth={strokeWidthPx}
            strokeScaleEnabled={false}
            hitStrokeWidth={hitStrokeWidth}
            lineCap={el.line_cap || 'butt'}
            lineJoin={el.line_join || 'miter'}
            listening={true}
        />
    );
}
