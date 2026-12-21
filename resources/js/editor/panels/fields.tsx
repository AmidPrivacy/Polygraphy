import { useId, useState } from 'react';
import type { ReactNode } from 'react';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { cn } from '@/lib/utils';
import { round2 } from '../geometry';
import { t } from '../strings';

export function Section({
    title,
    children,
}: {
    title: string;
    children: ReactNode;
}) {
    return (
        <section className="space-y-3 border-b border-border p-4 last:border-b-0">
            <h3 className="text-xs font-semibold tracking-wide text-muted-foreground uppercase">
                {title}
            </h3>
            {children}
        </section>
    );
}

function Field({
    label,
    id,
    children,
    className,
}: {
    label: string;
    id: string;
    children: ReactNode;
    className?: string;
}) {
    return (
        <div className={cn('grid gap-1.5', className)}>
            <Label
                htmlFor={id}
                className="text-xs font-normal text-muted-foreground"
            >
                {label}
            </Label>
            {children}
        </div>
    );
}

interface NumberFieldProps {
    label: string;
    value: number;
    onChange: (value: number) => void;
    step?: number;
    min?: number;
    max?: number;
    className?: string;
    /** The selected elements disagree: show the field empty. */
    mixed?: boolean;
}

/** Free typing; values are applied while in range and clamped on blur. */
export function NumberField({
    label,
    value,
    onChange,
    step = 0.1,
    min = -Infinity,
    max = Infinity,
    className,
    mixed = false,
}: NumberFieldProps) {
    const id = useId();
    const [draft, setDraft] = useState<string | null>(null);
    const clamp = (n: number) => Math.min(max, Math.max(min, n));

    return (
        <Field label={label} id={id} className={className}>
            <Input
                id={id}
                type="number"
                inputMode="decimal"
                className="h-8 px-2 text-sm"
                step={step}
                min={Number.isFinite(min) ? min : undefined}
                max={Number.isFinite(max) ? max : undefined}
                placeholder={mixed ? t.mixed : undefined}
                value={draft ?? (mixed ? '' : String(round2(value)))}
                onFocus={() => setDraft(mixed ? '' : String(round2(value)))}
                onChange={(e) => {
                    setDraft(e.target.value);
                    const n = Number(e.target.value);
                    if (
                        e.target.value !== '' &&
                        Number.isFinite(n) &&
                        n === clamp(n)
                    ) {
                        onChange(n);
                    }
                }}
                onBlur={() => {
                    const n = Number(draft);
                    if (
                        draft !== null &&
                        draft !== '' &&
                        Number.isFinite(n) &&
                        n !== clamp(n)
                    ) {
                        onChange(clamp(n));
                    }
                    setDraft(null);
                }}
            />
        </Field>
    );
}

const HEX6 = /^#[0-9a-f]{6}$/i;

/**
 * Colour picker + hex input. With `nullable`, a "none" checkbox switches it off (null).
 * `mixed`: the selected elements disagree, so the field shows empty.
 */
export function ColorField({
    label,
    value,
    onChange,
    nullable = false,
    mixed = false,
}: {
    label: string;
    value: string | null;
    onChange: (value: string | null) => void;
    nullable?: boolean;
    mixed?: boolean;
}) {
    const id = useId();
    const [draft, setDraft] = useState<string | null>(null);
    const hex = typeof value === 'string' ? value.slice(0, 7).toUpperCase() : '#000000';
    const off = value === null && !mixed;

    return (
        <Field label={label} id={id}>
            <div className="flex items-center gap-2">
                <input
                    type="color"
                    aria-label={label}
                    className="h-8 w-10 shrink-0 cursor-pointer rounded border border-input bg-transparent p-0.5 disabled:opacity-40"
                    value={mixed ? '#FFFFFF' : hex}
                    disabled={off}
                    onChange={(e) => onChange(e.target.value.toUpperCase())}
                />
                <Input
                    id={id}
                    className="h-8 px-2 font-mono text-sm uppercase"
                    maxLength={7}
                    disabled={off}
                    placeholder={mixed ? t.mixed : undefined}
                    value={draft ?? (mixed || value === null ? '' : hex)}
                    onFocus={() => setDraft(mixed ? '' : hex)}
                    onChange={(e) => {
                        const v = e.target.value.startsWith('#')
                            ? e.target.value
                            : `#${e.target.value}`;
                        setDraft(v);
                        if (HEX6.test(v)) {
                            onChange(v.toUpperCase());
                        }
                    }}
                    onBlur={() => setDraft(null)}
                />
                {nullable && (
                    <label className="flex shrink-0 items-center gap-1 text-xs text-muted-foreground">
                        <input
                            type="checkbox"
                            checked={off}
                            onChange={(e) =>
                                onChange(e.target.checked ? null : '#000000')
                            }
                        />
                        {t.none}
                    </label>
                )}
            </div>
        </Field>
    );
}

export function SelectField<T extends string | number>({
    label,
    value,
    options,
    onChange,
    className,
    mixed = false,
}: {
    label: string;
    value: T;
    options: readonly { value: T; label: string }[];
    onChange: (value: T) => void;
    className?: string;
    mixed?: boolean;
}) {
    const id = useId();

    return (
        <Field label={label} id={id} className={className}>
            <select
                id={id}
                className="h-8 rounded-md border border-input bg-transparent px-2 text-sm shadow-xs outline-none focus-visible:ring-[3px] focus-visible:ring-ring/50"
                value={mixed ? '' : String(value)}
                onChange={(e) => {
                    const option = options.find(
                        (o) => String(o.value) === e.target.value,
                    );
                    if (option) {
                        onChange(option.value);
                    }
                }}
            >
                {mixed && (
                    <option value="" disabled hidden>
                        {t.mixed}
                    </option>
                )}
                {options.map((o) => (
                    <option key={String(o.value)} value={String(o.value)}>
                        {o.label}
                    </option>
                ))}
            </select>
        </Field>
    );
}

/** A row of mutually exclusive small buttons. */
export function ChoiceButtons<T extends string>({
    label,
    value,
    options,
    onChange,
    mixed = false,
}: {
    label: string;
    value: T;
    options: readonly { value: T; label: ReactNode; title: string }[];
    onChange: (value: T) => void;
    /** No option is highlighted. */
    mixed?: boolean;
}) {
    return (
        <div className="grid gap-1.5">
            <span className="text-xs text-muted-foreground">{label}</span>
            <div
                className="inline-flex rounded-md border border-input p-0.5"
                role="radiogroup"
                aria-label={label}
            >
                {options.map((o) => {
                    const on = !mixed && value === o.value;

                    return (
                        <button
                            key={o.value}
                            type="button"
                            role="radio"
                            aria-checked={on}
                            title={o.title}
                            onClick={() => onChange(o.value)}
                            className={cn(
                                'flex h-7 flex-1 items-center justify-center rounded px-2 text-sm',
                                on
                                    ? 'bg-accent text-accent-foreground'
                                    : 'text-muted-foreground hover:bg-accent/50',
                            )}
                        >
                            {o.label}
                        </button>
                    );
                })}
            </div>
        </div>
    );
}
