import type Konva from 'konva';
import type { KonvaEventObject } from 'konva/lib/Node';
import { useEffect, useRef, useState } from 'react';

// Suppress Konva warnings about NaN values
const originalWarn = console.warn;
console.warn = (...args: any[]) => {
    const message = args[0]?.toString() || '';
    if (message.includes('Konva warning') || message.includes('NaN')) {
        return;
    }
    originalWarn.apply(console, args);
};
import { Group, Layer, Rect, Stage, Text, Transformer } from 'react-konva';
import type { ElementUpdate } from '../align';
import { round2 } from '../geometry';
import type { ZoneIssue } from '../geometry';
import type { Asset, Canvas, Layout, LayoutElement, Page } from '../types';
import { ElementNode } from './element-node';
import {
    GUIDE_COLORS,
    Guides,
    IssueOutlines,
    MarqueeBox,
    SnapGuides,
    SpacingGuides,
} from './guides';
import { useElementSize, useFontsVersion, useHtmlImage } from './hooks';
import { useMarquee } from './use-marquee';
import { useSnapping } from './use-snapping';
import type { SnapHandlers } from './use-snapping';

/** Room around the bleed box, in px. */
const PADDING = 40;

const CORNERS = ['top-left', 'top-right', 'bottom-left', 'bottom-right'];
const ALL_ANCHORS = [
    ...CORNERS,
    'top-center',
    'middle-left',
    'middle-right',
    'bottom-center',
];

interface Props {
    layout: Layout;
    page: Page;
    selectedIds: string[];
    assets: Map<string, Asset>;
    assetsMap?: Record<string, string>;
    issues: Map<string, ZoneIssue>;
    onSelect: (ids: string[]) => void;
    onToggle: (id: string) => void;
    onChange: (updates: ElementUpdate[]) => void;
    onEditText: (id: string) => void;
}

/** 0–360, within the validator's −360…360. */
const normalizeRotation = (deg: number) => round2(((deg % 360) + 360) % 360);

export default function EditorCanvas({
    layout,
    page,
    selectedIds,
    assets,
    assetsMap,
    issues,
    onSelect,
    onToggle,
    onChange,
    onEditText,
}: Props) {
    // Guard: layout and page must exist
    if (!layout || !layout.canvas || !page) {
        return <div className="flex items-center justify-center w-full h-full text-gray-400">Loading...</div>;
    }

    const containerRef = useRef<HTMLDivElement>(null);
    const stageRef = useRef<Konva.Stage>(null);
    const transformerRef = useRef<Konva.Transformer>(null);
    const { width, height } = useElementSize(containerRef);
    const fontsVersion = useFontsVersion(layout);
    const [showDebugOverlay, setShowDebugOverlay] = useState(false);

    // Toggle overlay with Ctrl+Shift+D
    useEffect(() => {
        const onKeyDown = (e: KeyboardEvent) => {
            if (e.ctrlKey && e.shiftKey && e.key === 'D') {
                e.preventDefault();
                setShowDebugOverlay(prev => !prev);
                console.log('[OVERLAY]', 'Debug overlay toggled:', !showDebugOverlay);
            }
        };
        window.addEventListener('keydown', onKeyDown);
        return () => window.removeEventListener('keydown', onKeyDown);
    }, [showDebugOverlay]);

    // Sanitize elements: fix NaN values before rendering
    // Filter to remove undefined/null and duplicates by id
    const elementIds = new Set<string>();
    const cleanElements = page.elements
        .filter((el: any) => {
            if (!el || !el.id || elementIds.has(el.id)) return false;
            elementIds.add(el.id);
            return true;
        })
        .map((el: any) => ({
            ...el,
        }))
        // Sort by z-order: frames/backgrounds first, then images, then other content
        .sort((a: any, b: any) => {
            const aIsFrame = a.id?.includes('photo_frame') || a.id?.includes('logo_card');
            const bIsFrame = b.id?.includes('photo_frame') || b.id?.includes('logo_card');
            const aIsImage = a.type === 'img' || a.type === 'image';
            const bIsImage = b.type === 'img' || b.type === 'image';

            if (aIsFrame && !bIsFrame) return -1;
            if (!aIsFrame && bIsFrame) return 1;
            if (aIsImage && !bIsImage && !aIsFrame && !bIsFrame) return 1;
            if (!aIsImage && bIsImage && !aIsFrame && !bIsFrame) return -1;
            return 0;
        });

    const canvas: Canvas = layout.canvas;
    const b = canvas.bleed_mm;
    const totalW = canvas.width_mm + 2 * b;
    const totalH = canvas.height_mm + 2 * b;

    // px per mm, so the whole bleed box fits; content layers are scaled by it and keep mm units.
    const scale = Math.max(
        0.1,
        Math.min(
            (width - 2 * PADDING) / totalW,
            (height - 2 * PADDING) / totalH,
        ),
    );
    const origin = {
        x: (width - totalW * scale) / 2 + b * scale,
        y: (height - totalH * scale) / 2 + b * scale,
    };
    const mmLayer = { x: origin.x, y: origin.y, scaleX: scale, scaleY: scale };

    // Store scale globally for icon logging (mm to px conversion)
    (window as any).__konvaScale = scale;

    // 🔍 CRITICAL DEBUG: Log stage/layer configuration
    console.log('[STAGE CONFIG]', {
        containerWidth_px: width,
        containerHeight_px: height,
        canvasSize_mm: { width_mm: canvas.width_mm, height_mm: canvas.height_mm, bleed_mm: b, totalW, totalH },
        calculated_scale: scale,
        note: `1 mm = ${scale} px on screen. Text pt→px conversion should NOT be multiplied by this scale.`,
        mmLayer_transform: mmLayer,
        origin_px: origin,
    });

    console.log('🖼️ EditorCanvas rendering:', {
        pageElementsCount: page.elements.length,
        canvasSize: { width, height },
        mmPerPx_scale: scale,
        stageTransform: mmLayer,
        firstElement: cleanElements[0],
    });

    // ✅ Debug: show ALL elements with sorting
    console.log('📋 ALL ELEMENTS (sorted):', cleanElements.map((el, idx) => ({
        idx,
        id: el.id,
        type: el.type,
        x_mm: el.x,
        y_mm: el.y,
        width_mm: el.width,
        height_mm: el.height,
        isFrame: el.id?.includes('photo_frame') || el.id?.includes('logo_card'),
        isImage: el.type === 'img' || el.type === 'image',
        asset_code: el.asset_code,
    })));

    const multi = selectedIds.length > 1;
    const single =
        selectedIds.length === 1
            ? page.elements.find((e) => e.id === selectedIds[0])
            : undefined;

    const snapping = useSnapping({
        canvas,
        elements: page.elements,
        selectedIds,
        scale,
        origin,
        transformerRef,
    });
    const marquee = useMarquee({
        stageRef,
        elements: page.elements,
        toMm: (p) => ({
            x: (p.x - origin.x) / scale,
            y: (p.y - origin.y) / scale,
        }),
        onFinish: (ids, additive) => {
            if (ids === null) {
                if (!additive) {
                    onSelect([]);
                }
            } else {
                onSelect(
                    additive ? [...new Set([...selectedIds, ...ids])] : ids,
                );
            }
        },
    });

    // Attach the transformer to the selected nodes (nodes are found by their id).
    useEffect(() => {
        const transformer = transformerRef.current;
        if (!transformer) {
            return;
        }
        const stage = stageRef.current;
        const nodes = selectedIds
            .map((id) => stage?.findOne(`#${id}`))
            .filter((n): n is Konva.Node => n !== undefined);
        transformer.nodes(nodes);
        transformer.getLayer()?.batchDraw();
    }, [selectedIds, page, fontsVersion, width, height]);

    const isBackground = (e: KonvaEventObject<MouseEvent | TouchEvent>) =>
        e.target === e.target.getStage() ||
        e.target.name() === 'page-background';

    const onStageMouseDown = (e: KonvaEventObject<MouseEvent>) => {
        if (e.evt.button !== 0 || !isBackground(e)) {
            return;
        }
        const at = e.target.getStage()?.getPointerPosition();
        if (at) {
            marquee.start(at, e.evt.shiftKey || e.evt.ctrlKey || e.evt.metaKey);
        }
    };

    const onStageTouchStart = (e: KonvaEventObject<TouchEvent>) => {
        if (isBackground(e)) {
            onSelect([]);
        }
    };

    // Shift/Ctrl/Cmd adds or removes; a plain press keeps a selection it belongs to, so
    // the whole selection can be dragged, and a plain click then narrows it.
    const onPress = (id: string, additive: boolean) => {
        if (additive) {
            onToggle(id);
        } else if (!selectedIds.includes(id)) {
            onSelect([id]);
        }
    };
    const onClick = (id: string, additive: boolean) => {
        if (!additive && multi) {
            onSelect([id]);
        }
    };

    const onDragEnd = () => {
        const updates = snapping.handlers.finish();
        if (updates) {
            onChange(updates);
        }
    };

    // The transformer scales the groups; bake the scale into width/height and reset it.
    const onTransformEnd = () => {
        snapping.clear();
        const nodes = transformerRef.current?.nodes() ?? [];
        const updates: ElementUpdate[] = [];
        for (const node of nodes) {
            const el = page.elements.find((e) => e.id === node.id());
            if (!el) {
                continue;
            }
            const w = Math.max(1, el.width * Math.abs(node.scaleX()));
            const h = Math.max(1, el.height * Math.abs(node.scaleY()));
            node.scale({ x: 1, y: 1 });
            updates.push({
                id: el.id,
                patch: {
                    width: round2(w),
                    height: round2(h),
                    x: round2(node.x() - w / 2),
                    y: round2(node.y() - h / 2),
                    rotation: normalizeRotation(node.rotation()),
                },
            });
        }
        onChange(updates);
    };

    return (
        <div ref={containerRef} className="absolute inset-0">
            {width > 0 && (
                <Stage
                    ref={stageRef}
                    width={width}
                    height={height}
                    onMouseDown={onStageMouseDown}
                    onTouchStart={onStageTouchStart}
                >
                    <Layer {...mmLayer}>
                        {/* The printer trims everything outside the bleed box. */}
                        <Group
                            clipX={-b}
                            clipY={-b}
                            clipWidth={totalW}
                            clipHeight={totalH}
                            clipFunc={(ctx) => {
                                const radius = 3; // 3mm corner radius in px
                                ctx.roundRect(-b, -b, totalW, totalH, radius);
                            }}
                        >
                            <Rect
                                name="page-background"
                                x={-b}
                                y={-b}
                                width={totalW}
                                height={totalH}
                                fill={page.background}
                                shadowColor="#000"
                                shadowBlur={12 / scale}
                                shadowOpacity={0.15}
                            />
                            {cleanElements.map((el) => {
                                let imageUrl: string | undefined;
                                if (el.type === 'img' || el.type === 'image') {
                                    const asset = assets.get(el.asset_code);
                                    // Try: asset from map → API assetsMap → placeholder
                                    imageUrl = asset?.url || (assetsMap?.[el.asset_code]) || getPlaceholderImageUrl(el.asset_code);
                                    if (!imageUrl) {
                                        console.warn(`No image found for asset_code: ${el.asset_code}`);
                                    } else if (assetsMap?.[el.asset_code]) {
                                        console.log(`✓ Resolved ${el.asset_code} from API assets_map:`, imageUrl);
                                    }
                                }
                                return (
                                    <ElementWithImage
                                        // Remount text when fonts arrive, so Konva re-measures it.
                                        key={
                                            el.type === 'text'
                                                ? `${el.id}:${fontsVersion}`
                                                : el.id
                                        }
                                        el={el}
                                        page={page}
                                        url={imageUrl}
                                        onPress={onPress}
                                        onClick={onClick}
                                        onDragEnd={onDragEnd}
                                        onEditText={onEditText}
                                        snap={snapping.handlers}
                                        outlined={
                                            multi && selectedIds.includes(el.id)
                                        }
                                    />
                                );
                            })}
                        </Group>
                    </Layer>

                    <Layer {...mmLayer} listening={false}>
                        <Guides canvas={canvas} />
                        <IssueOutlines
                            elements={page.elements}
                            issues={issues}
                        />
                        <SnapGuides
                            canvas={canvas}
                            lines={snapping.display.lines}
                        />
                        <SpacingGuides
                            guides={snapping.display.spacing}
                            scale={scale}
                        />
                        <MarqueeBox box={marquee.box} />
                    </Layer>

                    <Layer>
                        <Transformer
                            ref={transformerRef}
                            rotationSnaps={[0, 45, 90, 135, 180, 225, 270, 315]}
                            rotationSnapTolerance={4}
                            flipEnabled={false}
                            // A group scales evenly from its corners: stretching one axis
                            // would skew rotated members.
                            keepRatio={multi || single?.type === 'img'}
                            enabledAnchors={multi ? CORNERS : ALL_ANCHORS}
                            anchorStroke={GUIDE_COLORS.trim}
                            borderStroke={GUIDE_COLORS.trim}
                            anchorSize={9}
                            anchorDragBoundFunc={snapping.anchorBound}
                            onTransformEnd={onTransformEnd}
                            // Nothing smaller than 1 mm.
                            boundBoxFunc={(oldBox, newBox) =>
                                Math.abs(newBox.width) < scale ||
                                Math.abs(newBox.height) < scale
                                    ? oldBox
                                    : newBox
                            }
                        />
                    </Layer>

                    {showDebugOverlay && (
                        <Layer {...mmLayer} listening={false}>
                            {cleanElements.map((el) => (
                                <Text
                                    key={`debug-${el.id}`}
                                    x={el.x}
                                    y={el.y}
                                    text={`${el.id}\n${el.type}\n${el.width}×${el.height}mm`}
                                    fontSize={2}
                                    fill="#FF0000"
                                    fontFamily="monospace"
                                    listening={false}
                                />
                            ))}
                        </Layer>
                    )}
                </Stage>
            )}
        </div>
    );
}

function ElementWithImage({
    el,
    page,
    url,
    ...props
}: {
    el: LayoutElement;
    page: Page;
    url: string | undefined;
    onPress: (id: string, additive: boolean) => void;
    onClick: (id: string, additive: boolean) => void;
    onDragEnd: () => void;
    onEditText: (id: string) => void;
    snap: SnapHandlers;
    outlined: boolean;
}) {
    const image = useHtmlImage(url);

    return <ElementNode el={el} page={page} image={image} {...props} />;
}

function getPlaceholderImageUrl(assetCode: string | undefined): string | undefined {
    if (!assetCode) return undefined;

    // Map common asset codes to placeholder images for mock/dev mode
    const placeholders: Record<string, string> = {
        img_1: 'data:image/svg+xml,%3Csvg xmlns=%22http://www.w3.org/2000/svg%22 width=%22400%22 height=%22500%22%3E%3Crect fill=%22%23E0E7FF%22 width=%22400%22 height=%22500%22/%3E%3Ctext x=%2250%25%22 y=%2250%25%22 font-size=%2232%22 fill=%22%236366F1%22 text-anchor=%22middle%22 dy=%22.3em%22%3Eimg_1%3C/text%3E%3C/svg%3E',
        img_2: 'data:image/svg+xml,%3Csvg xmlns=%22http://www.w3.org/2000/svg%22 width=%22200%22 height=%22200%22%3E%3Crect fill=%22%23E0E7FF%22 width=%22200%22 height=%22200%22/%3E%3Ctext x=%2250%25%22 y=%2250%25%22 font-size=%2224%22 fill=%22%236366F1%22 text-anchor=%22middle%22 dy=%22.3em%22%3Eimg_2%3C/text%3E%3C/svg%3E',
    };

    const placeholder = placeholders[assetCode];
    if (!placeholder) {
        console.debug(`No placeholder for asset_code: ${assetCode}, generating generic placeholder`);
        // Generate a generic placeholder for unknown asset codes
        return `data:image/svg+xml,%3Csvg xmlns=%22http://www.w3.org/2000/svg%22 width=%22200%22 height=%22200%22%3E%3Crect fill=%22%23F3F4F6%22 width=%22200%22 height=%22200%22/%3E%3Ctext x=%2250%25%22 y=%2250%25%22 font-size=%2214%22 fill=%22%239CA3AF%22 text-anchor=%22middle%22 dy=%22.3em%22%3E${encodeURIComponent(assetCode)}%3C/text%3E%3C/svg%3E`;
    }
    return placeholder;
}
