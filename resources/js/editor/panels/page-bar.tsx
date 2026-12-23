import { Plus, X } from 'lucide-react';
import { cn } from '@/lib/utils';
import { GUIDE_COLORS } from '../canvas/guides';
import { t } from '../strings';
import type { Page } from '../types';

interface Props {
    pages: Page[];
    pageIndex: number;
    onPage: (index: number) => void;
    onAddBack: () => void;
    onRemoveBack: () => void;
}

/** Front/back tabs above the canvas, with single/double page toggle. */
export function PageTabs({
    pages,
    pageIndex,
    onPage,
    onAddBack,
    onRemoveBack,
}: Props) {
    const isSingle = pages.length === 1;

    return (
        <div className="flex items-center gap-1">
            {/* Single/Double toggle */}
            <div className="flex items-center gap-1 border-r border-border pr-1 mr-1">
                <button
                    type="button"
                    onClick={onAddBack}
                    className={cn(
                        'rounded-md px-3 py-1 text-sm transition-colors',
                        isSingle
                            ? 'bg-background font-medium shadow-sm'
                            : 'text-muted-foreground hover:bg-background/60',
                    )}
                    title={isSingle ? undefined : t.removeBack}
                >
                    {t.single}
                </button>
                <button
                    type="button"
                    onClick={() => {
                        if (pages.length === 1) {
                            onAddBack();
                        } else if (pages[1].elements.length === 0 || window.confirm(t.removeBackConfirm)) {
                            onRemoveBack();
                        }
                    }}
                    className={cn(
                        'rounded-md px-3 py-1 text-sm transition-colors',
                        !isSingle
                            ? 'bg-background font-medium shadow-sm'
                            : 'text-muted-foreground hover:bg-background/60',
                    )}
                >
                    {t.double}
                </button>
            </div>

            {/* Front/Back page tabs (only show when double) */}
            {!isSingle && (
                <>
                    {pages.map((page, i) => (
                        <button
                            key={page.side}
                            type="button"
                            onClick={() => onPage(i)}
                            className={cn(
                                'rounded-md px-3 py-1 text-sm',
                                i === pageIndex
                                    ? 'bg-background font-medium shadow-sm'
                                    : 'text-muted-foreground hover:bg-background/60',
                            )}
                        >
                            {page.side === 'front' ? t.front : t.back}
                        </button>
                    ))}
                </>
            )}
        </div>
    );
}

/** Explains the three guide lines drawn on the canvas. */
export function GuideLegend() {
    const items = [
        { color: GUIDE_COLORS.bleed, dashed: true, label: t.legendBleed },
        { color: GUIDE_COLORS.trim, dashed: false, label: t.legendTrim },
        { color: GUIDE_COLORS.safe, dashed: true, label: t.legendSafe },
    ];

    return (
        <ul className="flex flex-wrap items-center gap-4 text-xs text-muted-foreground">
            {items.map((item) => (
                <li key={item.label} className="flex items-center gap-1.5">
                    <span
                        className="inline-block w-5 border-t-2"
                        style={{
                            borderColor: item.color,
                            borderStyle: item.dashed ? 'dashed' : 'solid',
                        }}
                    />
                    {item.label}
                </li>
            ))}
        </ul>
    );
}
