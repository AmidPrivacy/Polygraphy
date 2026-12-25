import {
    AlignCenter,
    AlignLeft,
    AlignRight,
    ArrowDown,
    ArrowDownToLine,
    ArrowUp,
    ArrowUpToLine,
    Copy,
    Trash2,
} from 'lucide-react';
import type { RefObject } from 'react';
import { Button } from '@/components/ui/button';
import { t } from '../strings';
import { FONT_WEIGHTS, FONTS, MIN_FONT_SIZE_PT } from '../types';
import type {
    Asset,
    Canvas,
    ChipElement,
    ElementPatch,
    IconElement,
    ImgElement,
    LayoutElement,
    Page,
    RectElement,
    TextElement,
} from '../types';
import type { EditorActions } from '../use-editor-state';
import {
    ChoiceButtons,
    ColorField,
    NumberField,
    Section,
    SelectField,
} from './fields';
import { ArrangeSection, SelectionActions } from './arrange-panel';

interface Props {
    page: Page;
    selection: LayoutElement[];
    canvas: Canvas;
    assets: Asset[];
    actions: EditorActions;
    textInputRef: RefObject<HTMLTextAreaElement | null>;
}

/**
 * Edits the selection. With several elements, a change applies to all of them in one
 * undo step, and a field whose values differ shows «Müxtəlif». Text, shape and image
 * fields apply to the elements of that type in the selection.
 */
export function PropertiesPanel({
    page,
    selection,
    canvas,
    assets,
    actions,
    textInputRef,
}: Props) {
    if (selection.length === 0) {
        return (
            <>
                <Section title={t.page}>
                    <ColorField
                        label={t.background}
                        value={page.background}
                        onChange={(c) => c && actions.setBackground(c)}
                    />
                </Section>
                <div className="space-y-2 p-4 text-sm text-muted-foreground">
                    <p>{t.nothingSelected}</p>
                    <p>{t.multiSelectHint}</p>
                </div>
            </>
        );
    }

    const single = selection.length === 1 ? selection[0] : null;
    const texts = selection.filter((e): e is TextElement => e.type === 'text');
    const chips = selection.filter((e): e is ChipElement => e.type === 'chip');
    const icons = selection.filter((e): e is IconElement => e.type === 'icon');
    const rects = selection.filter((e): e is RectElement => e.type === 'rect');
    const images = selection.filter((e): e is ImgElement => e.type === 'img');
    // «Mətn (2)» when only some of the selection is text.
    const title = (name: string, n: number) =>
        n < selection.length ? t.ofSelection(name, n) : name;

    return (
        <>
            {!single && (
                <SelectionActions elements={selection} actions={actions} />
            )}
            {texts.length > 0 && (
                <TextFields
                    els={texts}
                    set={setter(texts, actions)}
                    title={title(t.text, texts.length)}
                    textInputRef={single ? textInputRef : null}
                />
            )}
            {chips.length > 0 && (
                <TextFields
                    els={chips as unknown as TextElement[]}
                    set={setter(chips as unknown as TextElement[], actions)}
                    title={title(t.text, chips.length)}
                    textInputRef={single && single.type === 'chip' ? textInputRef : null}
                />
            )}
            {icons.length > 0 && (
                <IconFields
                    els={icons}
                    set={setter(icons as unknown as IconElement[], actions)}
                    title={title('Icon', icons.length)}
                />
            )}
            {rects.length > 0 && (
                <RectFields
                    els={rects}
                    set={setter(rects, actions)}
                    title={title(t.addRect, rects.length)}
                />
            )}
            {images.length > 0 && (
                <ImageFields
                    els={images}
                    set={setter(images, actions)}
                    title={title(t.image, images.length)}
                    assets={assets}
                />
            )}
            <BoxFields els={selection} set={setter(selection, actions)} />
            <ArrangeSection
                elements={selection}
                canvas={canvas}
                actions={actions}
            />
            {single && <LayerActions el={single} actions={actions} />}
        </>
    );
}

/** A patch for every element, or one worked out per element. */
type Setter<T extends LayoutElement> = (
    patch: ElementPatch | ((el: T) => ElementPatch),
    tag?: string,
) => void;

/**
 * Applies a patch to all `els` as one undo step. `tag` groups rapid edits of one field
 * (typing, dragging a colour) into a single step; it defaults to the patched keys.
 */
function setter<T extends LayoutElement>(
    els: T[],
    actions: EditorActions,
): Setter<T> {
    return (patch, tag) => {
        const patchOf = (el: T) =>
            typeof patch === 'function' ? patch(el) : patch;
        actions.updateMany(
            els.map((el) => ({ id: el.id, patch: patchOf(el) })),
            tag ?? Object.keys(patchOf(els[0])).join(','),
        );
    };
}

/** The first element's value, and whether the others disagree. */
function shared<T extends LayoutElement, K extends keyof T>(
    els: T[],
    key: K,
): { value: T[K]; mixed: boolean } {
    const value = els[0][key];

    return { value, mixed: els.some((e) => e[key] !== value) };
}

function BoxFields({
    els,
    set,
}: {
    els: LayoutElement[];
    set: Setter<LayoutElement>;
}) {
    const opacity = shared(els, 'opacity');

    return (
        <Section title={t.position}>
            <div className="grid grid-cols-2 gap-2">
                <NumberField
                    label="X"
                    {...shared(els, 'x')}
                    onChange={(x) => set({ x })}
                />
                <NumberField
                    label="Y"
                    {...shared(els, 'y')}
                    onChange={(y) => set({ y })}
                />
                <NumberField
                    label={t.width}
                    {...shared(els, 'width')}
                    min={1}
                    onChange={(width) => set({ width })}
                />
                <NumberField
                    label={t.height}
                    {...shared(els, 'height')}
                    min={1}
                    onChange={(height) => set({ height })}
                />
                <NumberField
                    label={t.rotation}
                    {...shared(els, 'rotation')}
                    step={1}
                    min={-360}
                    max={360}
                    onChange={(rotation) => set({ rotation })}
                />
                <NumberField
                    label={t.opacity}
                    value={opacity.value * 100}
                    mixed={opacity.mixed}
                    step={5}
                    min={0}
                    max={100}
                    onChange={(v) => set({ opacity: v / 100 })}
                />
            </div>
        </Section>
    );
}

const FONT_OPTIONS = FONTS.map((f) => ({ value: f, label: f }));
const WEIGHT_OPTIONS = FONT_WEIGHTS.map((w) => ({
    value: w,
    label: String(w),
}));

function TextFields({
    els,
    set,
    title,
    textInputRef,
}: {
    els: TextElement[];
    set: Setter<TextElement>;
    title: string;
    /** Only for a single element: typing one text into several is rarely wanted. */
    textInputRef: RefObject<HTMLTextAreaElement | null> | null;
}) {
    return (
        <Section title={title}>
            {textInputRef && (
                <textarea
                    ref={textInputRef}
                    aria-label={t.text}
                    className="min-h-20 w-full rounded-md border border-input bg-transparent px-2 py-1.5 text-sm shadow-xs outline-none focus-visible:ring-[3px] focus-visible:ring-ring/50"
                    value={els[0].text}
                    maxLength={2000}
                    onChange={(e) => set({ text: e.target.value })}
                />
            )}
            <SelectField
                label={t.font}
                {...shared(els, 'font_family')}
                options={FONT_OPTIONS}
                onChange={(font_family) => set({ font_family })}
            />
            <div className="grid grid-cols-2 gap-2">
                <NumberField
                    label={t.size}
                    {...shared(els, 'font_size_pt')}
                    step={0.5}
                    min={MIN_FONT_SIZE_PT}
                    max={200}
                    onChange={(font_size_pt) => set({ font_size_pt })}
                />
                <SelectField
                    label={t.weight}
                    {...shared(els, 'font_weight')}
                    options={WEIGHT_OPTIONS}
                    onChange={(font_weight) => set({ font_weight })}
                />
            </div>
            <div className="flex items-end gap-2">
                <ChoiceButtons
                    label={t.align}
                    {...shared(els, 'align')}
                    onChange={(align) => set({ align })}
                    options={[
                        {
                            value: 'left',
                            label: <AlignLeft className="size-4" />,
                            title: t.alignLeft,
                        },
                        {
                            value: 'center',
                            label: <AlignCenter className="size-4" />,
                            title: t.alignCenter,
                        },
                        {
                            value: 'right',
                            label: <AlignRight className="size-4" />,
                            title: t.alignRight,
                        },
                    ]}
                />
                <ChoiceButtons
                    label={t.italic}
                    {...shared(els, 'font_style')}
                    onChange={(font_style) => set({ font_style })}
                    options={[
                        { value: 'normal', label: 'A', title: t.normal },
                        {
                            value: 'italic',
                            label: <span className="italic">A</span>,
                            title: t.italic,
                        },
                    ]}
                />
            </div>
            <ColorField
                label={t.color}
                {...shared(els, 'color')}
                onChange={(color) => color && set({ color })}
            />
            <div className="grid grid-cols-2 gap-2">
                <NumberField
                    label={t.lineHeight}
                    {...shared(els, 'line_height')}
                    step={0.05}
                    min={0.5}
                    max={3}
                    onChange={(line_height) => set({ line_height })}
                />
                <NumberField
                    label={t.letterSpacing}
                    {...shared(els, 'letter_spacing_mm')}
                    step={0.05}
                    min={-2}
                    max={10}
                    onChange={(letter_spacing_mm) => set({ letter_spacing_mm })}
                />
            </div>
        </Section>
    );
}

function RectFields({
    els,
    set,
    title,
}: {
    els: RectElement[];
    set: Setter<RectElement>;
    title: string;
}) {
    return (
        <Section title={title}>
            <ColorField
                label={t.fill}
                {...shared(els, 'fill')}
                nullable
                onChange={(fill) => set({ fill })}
            />
            <ColorField
                label={t.stroke}
                {...shared(els, 'stroke')}
                nullable
                onChange={(stroke) =>
                    // Turning a stroke on with 0 width would show nothing.
                    set(
                        (el) =>
                            stroke && el.stroke_width_mm === 0
                                ? { stroke, stroke_width_mm: 0.3 }
                                : { stroke },
                        'stroke',
                    )
                }
            />
            <div className="grid grid-cols-2 gap-2">
                <NumberField
                    label={t.strokeWidth}
                    {...shared(els, 'stroke_width_mm')}
                    min={0}
                    onChange={(stroke_width_mm) => set({ stroke_width_mm })}
                />
                <NumberField
                    label={t.radius}
                    {...shared(els, 'radius_mm')}
                    min={0}
                    onChange={(radius_mm) => set({ radius_mm })}
                />
            </div>
        </Section>
    );
}

function ImageFields({
    els,
    set,
    title,
    assets,
}: {
    els: ImgElement[];
    set: Setter<ImgElement>;
    title: string;
    assets: Asset[];
}) {
    const asset = shared(els, 'asset_code');
    const options = assets.map((a) => ({
        value: a.asset_code,
        label: a.original_name,
    }));
    for (const el of els) {
        if (!options.some((o) => o.value === el.asset_code)) {
            options.unshift({ value: el.asset_code, label: el.asset_code });
        }
    }

    const maskShape = shared(els, 'mask_shape');
    const zoom = shared(els, 'zoom');
    const cornerRadius = shared(els, 'corner_radius_mm');

    return (
        <Section title={title}>
            <SelectField
                label={t.image}
                {...asset}
                options={options}
                onChange={(asset_code) => set({ asset_code })}
            />
            <SelectField
                label={t.fit}
                {...shared(els, 'fit')}
                options={[
                    { value: 'contain', label: t.fitContain },
                    { value: 'cover', label: t.fitCover },
                ]}
                onChange={(fit) => set({ fit })}
            />
            <SelectField
                label={t.shape}
                {...maskShape}
                options={[
                    { value: 'none', label: t.shapeNone },
                    { value: 'rounded', label: t.shapeRounded },
                    { value: 'circle', label: t.shapeCircle },
                    { value: 'ellipse', label: t.shapeEllipse },
                ]}
                onChange={(mask_shape) => set({ mask_shape })}
            />
            {maskShape.value === 'rounded' && (
                <NumberField
                    label={t.radius}
                    value={cornerRadius.value ?? 2}
                    min={0}
                    max={10}
                    step={0.5}
                    onChange={(corner_radius_mm) => set({ corner_radius_mm })}
                />
            )}
            <NumberField
                label={t.zoom}
                value={zoom.value ?? 1}
                min={1}
                max={3}
                step={0.1}
                onChange={(zoom) => set({ zoom })}
            />
        </Section>
    );
}

function LayerActions({
    el,
    actions,
}: {
    el: LayoutElement;
    actions: EditorActions;
}) {
    const icon = 'size-8';

    return (
        <Section title={t.layer}>
            <div className="flex flex-wrap gap-1">
                <Button
                    variant="outline"
                    size="icon"
                    className={icon}
                    title={t.toFront}
                    onClick={() => actions.reorder(el.id, 'front')}
                >
                    <ArrowUpToLine />
                </Button>
                <Button
                    variant="outline"
                    size="icon"
                    className={icon}
                    title={t.forward}
                    onClick={() => actions.reorder(el.id, 'forward')}
                >
                    <ArrowUp />
                </Button>
                <Button
                    variant="outline"
                    size="icon"
                    className={icon}
                    title={t.backward}
                    onClick={() => actions.reorder(el.id, 'backward')}
                >
                    <ArrowDown />
                </Button>
                <Button
                    variant="outline"
                    size="icon"
                    className={icon}
                    title={t.toBack}
                    onClick={() => actions.reorder(el.id, 'back')}
                >
                    <ArrowDownToLine />
                </Button>
                <Button
                    variant="outline"
                    size="icon"
                    className={icon}
                    title={`${t.duplicate} (Ctrl+D)`}
                    onClick={() => actions.duplicate([el.id])}
                >
                    <Copy />
                </Button>
                <Button
                    variant="outline"
                    size="icon"
                    className={`${icon} text-destructive`}
                    title={`${t.delete} (Delete)`}
                    onClick={() => actions.remove([el.id])}
                >
                    <Trash2 />
                </Button>
            </div>
        </Section>
    );
}

function IconFields({
    els,
    set,
    title,
}: {
    els: IconElement[];
    set: Setter<IconElement>;
    title: string;
}) {
    const ICON_NAMES = [
        'phone',
        'mail',
        'globe',
        'map-pin',
        'clock',
        'whatsapp',
        'instagram',
        'linkedin',
    ];

    const nameOptions = ICON_NAMES.map((name) => ({
        value: name,
        label: name.charAt(0).toUpperCase() + name.slice(1).replace('-', ' '),
    }));

    return (
        <Section title={title}>
            <SelectField
                label="Icon"
                {...shared(els, 'name')}
                options={nameOptions}
                onChange={(name) => set({ name })}
            />
            <NumberField
                label="Size (mm)"
                {...shared(els, 'size')}
                min={1}
                max={10}
                step={0.5}
                onChange={(size) => set({ size })}
            />
            <ColorField
                label="Color"
                {...shared(els, 'icon_color')}
                onChange={(icon_color) => icon_color && set({ icon_color })}
            />
            <ColorField
                label="Background"
                {...shared(els, 'bg_fill')}
                onChange={(bg_fill) => bg_fill && set({ bg_fill })}
            />
        </Section>
    );
}
