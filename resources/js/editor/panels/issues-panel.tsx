import { CircleAlert, TriangleAlert } from 'lucide-react';
import type { ZoneIssue } from '../geometry';
import { t } from '../strings';
import type { LayoutElement } from '../types';
import { Section } from './fields';

/** Elements crossing the safe zone or bleed box; click one to select it. */
export function IssuesPanel({
    elements,
    issues,
    onSelect,
}: {
    elements: LayoutElement[];
    issues: Map<string, ZoneIssue>;
    onSelect: (id: string) => void;
}) {
    const flagged = elements.filter((el) => issues.has(el.id));

    return (
        <Section title={t.issues}>
            {flagged.length === 0 ? (
                <p className="text-xs text-muted-foreground">{t.noIssues}</p>
            ) : (
                <ul className="space-y-1">
                    {flagged.map((el) => {
                        const error = issues.get(el.id) === 'outside_bleed';
                        const Icon = error ? CircleAlert : TriangleAlert;

                        return (
                            <li key={el.id}>
                                <button
                                    type="button"
                                    onClick={() => onSelect(el.id)}
                                    className="flex w-full items-start gap-2 rounded px-1 py-1 text-left text-xs hover:bg-accent"
                                >
                                    <Icon
                                        className={
                                            error
                                                ? 'mt-px size-3.5 shrink-0 text-red-600'
                                                : 'mt-px size-3.5 shrink-0 text-amber-500'
                                        }
                                    />
                                    <span>
                                        <span className="font-medium">
                                            {label(el)}
                                        </span>{' '}
                                        {error ? t.outsideBleed : t.outsideSafe}
                                    </span>
                                </button>
                            </li>
                        );
                    })}
                </ul>
            )}
        </Section>
    );
}

function label(el: LayoutElement): string {
    if (el.type === 'text') {
        const text = (el as any).text || '';
        const first = text.split('\n')[0].trim();

        return first
            ? `”${first.length > 24 ? `${first.slice(0, 24)}…` : first}”`
            : el.id;
    }

    return el.type === 'img'
        ? `${t.image} (${el.id})`
        : `${t.addRect} (${el.id})`;
}
