import {
    AlignCenterHorizontal,
    AlignCenterVertical,
    AlignEndHorizontal,
    AlignEndVertical,
    AlignHorizontalDistributeCenter,
    AlignStartHorizontal,
    AlignStartVertical,
    AlignVerticalDistributeCenter,
    Copy,
    Trash2,
} from 'lucide-react';
import type { ComponentType } from 'react';
import { Button } from '@/components/ui/button';
import { alignPatches, distributePatches } from '../align';
import type { Alignment } from '../align';
import { t } from '../strings';
import type { Canvas, LayoutElement } from '../types';
import type { EditorActions } from '../use-editor-state';
import { Section } from './fields';

const ALIGNMENTS: [Alignment, string, ComponentType][] = [
    ['left', t.alignLeft, AlignStartVertical],
    ['center', t.alignCenter, AlignCenterVertical],
    ['right', t.alignRight, AlignEndVertical],
    ['top', t.alignTop, AlignStartHorizontal],
    ['middle', t.alignMiddle, AlignCenterHorizontal],
    ['bottom', t.alignBottom, AlignEndHorizontal],
];

const icon = 'size-8';

/** Align to each other (several) or to the page (one); distribute three or more. */
export function ArrangeSection({
    elements,
    canvas,
    actions,
}: {
    elements: LayoutElement[];
    canvas: Canvas;
    actions: EditorActions;
}) {
    const several = elements.length > 1;
    const canDistribute = elements.length >= 3;

    return (
        <Section title={several ? t.arrange : t.alignToPage}>
            <div className="flex flex-wrap gap-1">
                {ALIGNMENTS.map(([to, label, Icon]) => (
                    <Button
                        key={to}
                        variant="outline"
                        size="icon"
                        className={icon}
                        title={label}
                        onClick={() =>
                            actions.updateMany(
                                alignPatches(elements, to, canvas),
                            )
                        }
                    >
                        <Icon />
                    </Button>
                ))}
            </div>
            {several && (
                <div className="flex flex-wrap gap-1">
                    {(
                        [
                            [
                                'x',
                                t.distributeH,
                                AlignHorizontalDistributeCenter,
                            ],
                            ['y', t.distributeV, AlignVerticalDistributeCenter],
                        ] as const
                    ).map(([axis, label, Icon]) => (
                        <Button
                            key={axis}
                            variant="outline"
                            size="icon"
                            className={icon}
                            disabled={!canDistribute}
                            title={
                                canDistribute ? label : t.distributeNeedsThree
                            }
                            onClick={() =>
                                actions.updateMany(
                                    distributePatches(elements, axis),
                                )
                            }
                        >
                            <Icon />
                        </Button>
                    ))}
                </div>
            )}
        </Section>
    );
}

/** Several elements selected: how many, and duplicate or delete them all. */
export function SelectionActions({
    elements,
    actions,
}: {
    elements: LayoutElement[];
    actions: EditorActions;
}) {
    const ids = elements.map((el) => el.id);

    return (
        <Section title={t.selectedCount(elements.length)}>
            <div className="flex flex-wrap gap-1">
                <Button
                    variant="outline"
                    size="icon"
                    className={icon}
                    title={`${t.duplicate} (Ctrl+D)`}
                    onClick={() => actions.duplicate(ids)}
                >
                    <Copy />
                </Button>
                <Button
                    variant="outline"
                    size="icon"
                    className={`${icon} text-destructive`}
                    title={`${t.delete} (Delete)`}
                    onClick={() => actions.remove(ids)}
                >
                    <Trash2 />
                </Button>
            </div>
        </Section>
    );
}
