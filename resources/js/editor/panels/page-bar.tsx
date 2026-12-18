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

/** Front/back tabs above the canvas. */
export function PageTabs({
    pages,
    pageIndex,
    onPage,
    onAddBack,
    onRemoveBack,
}: Props) {
    return (
        <div className="flex items-center gap-1">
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
            {pages.length === 1 ? (
                <button
                    type="button"
                    onClick={onAddBack}
                    className="flex items-center gap-1 rounded-md px-2 py-1 text-sm text-muted-foreground hover:bg-background/60"
                >
                    <Plus className="size-3.5" /> {t.addBack}
                </button>
            ) : (
                <button
                    type="button"
                    title={t.removeBack}
                    aria-label={t.removeBack}
                    onClick={() => {
                        if (
                            pages[1].elements.length === 0 ||
                            window.confirm(t.removeBackConfirm)
                        ) {
                            onRemoveBack();
                        }
                    }}
                    className="rounded-md p-1 text-muted-foreground hover:bg-background/60"
                >
                    <X className="size-3.5" />
                </button>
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
