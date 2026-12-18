import { Head, Link, router } from '@inertiajs/react';
import type { FormEvent, ReactNode } from 'react';
import { useState } from 'react';
import Heading from '@/components/heading';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import {
    Tooltip,
    TooltipContent,
    TooltipTrigger,
} from '@/components/ui/tooltip';
import { metrics as metricsRoute } from '@/routes/admin';

type Rate = number | null;

type Metrics = {
    period: { from: string; to: string };
    funnel: {
        designs_created: number;
        orders_placed: number;
        orders_paid: number;
        orders_shipped: number;
        orders_cancelled: number;
        design_to_order_rate: Rate;
        order_to_paid_rate: Rate;
        paid_to_shipped_rate: Rate;
    };
    ai: {
        generations: number;
        input_tokens: number;
        output_tokens: number;
        estimated_cost_usd: number;
        avg_cost_usd: number | null;
        avg_latency_ms: number | null;
        fallbacks: number;
        fallback_rate: Rate;
    };
    payments: {
        by_method: Record<
            PaymentMethod,
            {
                orders: number;
                paid: number;
                paid_azn: string;
                avg_verification_hours: number | null;
            }
        >;
        avg_verification_hours: number | null;
    };
    templates: {
        ordered_designs: number;
        opted_in: number;
        opt_in_rate: Rate;
        shared_designs: number;
        approved: number;
        approval_rate: Rate;
    };
};

type PaymentMethod = 'card_to_card' | 'terminal' | 'cash';

const METHOD_LABELS: Record<PaymentMethod, string> = {
    card_to_card: 'Kartdan karta',
    terminal: 'Terminal',
    cash: 'Nağd',
};

const PRESETS = [7, 30, 90] as const;

const int = new Intl.NumberFormat('az-AZ');
const fmtInt = (n: number) => int.format(n);
const fmtRate = (r: Rate) =>
    r === null ? '—' : `${(r * 100).toFixed(r < 0.1 ? 1 : 0)}%`;
const fmtHours = (h: number | null) => {
    if (h === null) {
        return '—';
    }

    return h < 1 ? `${Math.round(h * 60)} dəq` : `${h.toFixed(1)} saat`;
};
const fmtUsd = (n: number, digits = 2) => `$${n.toFixed(digits)}`;

function isoDate(d: Date): string {
    const local = new Date(d.getTime() - d.getTimezoneOffset() * 60_000);

    return local.toISOString().slice(0, 10);
}

function presetRange(days: number): { from: string; to: string } {
    const to = new Date();
    const from = new Date();
    from.setDate(to.getDate() - (days - 1));

    return { from: isoDate(from), to: isoDate(to) };
}

export default function MetricsPage({
    metrics,
    filters,
}: {
    metrics: Metrics;
    filters: { from: string; to: string };
}) {
    const [from, setFrom] = useState(filters.from);
    const [to, setTo] = useState(filters.to);

    const apply = (e: FormEvent) => {
        e.preventDefault();
        router.get(
            metricsRoute.url({ query: { from, to } }),
            {},
            { preserveScroll: true },
        );
    };

    const { funnel, ai, payments, templates } = metrics;

    return (
        <>
            <Head title="Göstəricilər" />
            <div className="space-y-8 p-4">
                <Heading
                    title="Göstəricilər"
                    description="Satış qıfı, AI istifadəsi, ödəniş və şablon göstəriciləri seçilmiş dövr üzrə (Bakı vaxtı)."
                />

                {/* Filters: one row above everything they affect */}
                <form
                    onSubmit={apply}
                    className="flex flex-wrap items-end gap-3"
                    aria-label="Dövr"
                >
                    <div className="flex gap-1">
                        {PRESETS.map((days) => {
                            const range = presetRange(days);
                            const active =
                                range.from === filters.from &&
                                range.to === filters.to;

                            return (
                                <Button
                                    key={days}
                                    size="sm"
                                    variant={active ? 'secondary' : 'ghost'}
                                    asChild
                                >
                                    <Link
                                        href={metricsRoute({ query: range })}
                                        preserveScroll
                                    >
                                        Son {days} gün
                                    </Link>
                                </Button>
                            );
                        })}
                    </div>
                    <div className="grid gap-1">
                        <Label htmlFor="from" className="text-xs">
                            Başlanğıc
                        </Label>
                        <Input
                            id="from"
                            type="date"
                            value={from}
                            max={to}
                            onChange={(e) => setFrom(e.target.value)}
                            className="h-8 w-40"
                        />
                    </div>
                    <div className="grid gap-1">
                        <Label htmlFor="to" className="text-xs">
                            Son
                        </Label>
                        <Input
                            id="to"
                            type="date"
                            value={to}
                            min={from}
                            onChange={(e) => setTo(e.target.value)}
                            className="h-8 w-40"
                        />
                    </div>
                    <Button type="submit" size="sm">
                        Göstər
                    </Button>
                </form>

                <Section
                    title="Satış qıfı"
                    description="Dövrdə yaradılan dizaynlar və verilən sifarişlər. Faiz: əvvəlki addımdan keçid."
                >
                    <Funnel
                        steps={[
                            {
                                label: 'Dizayn yaradılıb',
                                value: funnel.designs_created,
                                rate: null,
                            },
                            {
                                label: 'Sifariş verilib',
                                value: funnel.orders_placed,
                                rate: funnel.design_to_order_rate,
                            },
                            {
                                label: 'Ödənilib',
                                value: funnel.orders_paid,
                                rate: funnel.order_to_paid_rate,
                            },
                            {
                                label: 'Göndərilib',
                                value: funnel.orders_shipped,
                                rate: funnel.paid_to_shipped_rate,
                            },
                        ]}
                    />
                    <p className="mt-3 text-sm text-muted-foreground">
                        Ləğv edilmiş sifarişlər:{' '}
                        <span className="font-medium text-foreground tabular-nums">
                            {fmtInt(funnel.orders_cancelled)}
                        </span>
                    </p>
                </Section>

                <Section
                    title="AI istifadəsi"
                    description="ai_generation_logs üzrə. Ehtiyat (fallback) — Claude cavabı yararsız olduqda istifadə edilən hazır maket."
                >
                    <Tiles>
                        <Stat
                            label="Generasiya"
                            value={fmtInt(ai.generations)}
                        />
                        <Stat
                            label="Təxmini xərc"
                            value={fmtUsd(ai.estimated_cost_usd)}
                            hint={
                                ai.avg_cost_usd !== null
                                    ? `orta ${fmtUsd(ai.avg_cost_usd, 4)} / generasiya`
                                    : undefined
                            }
                        />
                        <Stat
                            label="Giriş / çıxış tokenləri"
                            value={`${fmtInt(ai.input_tokens)} / ${fmtInt(ai.output_tokens)}`}
                        />
                        <Stat
                            label="Orta gecikmə"
                            value={
                                ai.avg_latency_ms === null
                                    ? '—'
                                    : `${(ai.avg_latency_ms / 1000).toFixed(1)} san`
                            }
                        />
                        <Stat
                            label="Ehtiyat maket payı"
                            value={fmtRate(ai.fallback_rate)}
                            hint={`${fmtInt(ai.fallbacks)} / ${fmtInt(ai.generations)}`}
                        />
                    </Tiles>
                </Section>

                <Section
                    title="Ödəniş və icra"
                    description="Ödəniş üsulu üzrə sifarişlər. Yoxlama müddəti: sifarişin yaradılmasından ödənişin təsdiqinə qədər."
                >
                    <Tiles>
                        <Stat
                            label="Orta yoxlama müddəti"
                            value={fmtHours(payments.avg_verification_hours)}
                        />
                    </Tiles>
                    <div className="mt-4 overflow-x-auto rounded-xl border border-sidebar-border/70 dark:border-sidebar-border">
                        <table className="w-full text-sm">
                            <thead className="bg-muted/50 text-left text-muted-foreground">
                                <tr>
                                    <th className="px-4 py-2 font-medium">
                                        Üsul
                                    </th>
                                    <th className="px-4 py-2 text-right font-medium">
                                        Sifariş
                                    </th>
                                    <th className="px-4 py-2 text-right font-medium">
                                        Ödənilib
                                    </th>
                                    <th className="px-4 py-2 text-right font-medium">
                                        Ödənilən məbləğ
                                    </th>
                                    <th className="px-4 py-2 text-right font-medium">
                                        Orta yoxlama
                                    </th>
                                </tr>
                            </thead>
                            <tbody>
                                {(
                                    Object.keys(METHOD_LABELS) as PaymentMethod[]
                                ).map((method) => {
                                    const row = payments.by_method[method];

                                    return (
                                        <tr key={method} className="border-t">
                                            <td className="px-4 py-2">
                                                {METHOD_LABELS[method]}
                                            </td>
                                            <td className="px-4 py-2 text-right tabular-nums">
                                                {fmtInt(row.orders)}
                                            </td>
                                            <td className="px-4 py-2 text-right tabular-nums">
                                                {fmtInt(row.paid)}
                                            </td>
                                            <td className="px-4 py-2 text-right tabular-nums">
                                                {row.paid_azn} ₼
                                            </td>
                                            <td className="px-4 py-2 text-right tabular-nums">
                                                {fmtHours(
                                                    row.avg_verification_hours,
                                                )}
                                            </td>
                                        </tr>
                                    );
                                })}
                            </tbody>
                        </table>
                    </div>
                </Section>

                <Section
                    title="Şablon paylaşımı"
                    description="Razılıq: dövrdə sifariş edilən dizaynlardan paylaşmağa icazə verilənlər. Təsdiq: paylaşılan dizaynlardan şablon kimi təsdiqlənənlər."
                >
                    <Tiles>
                        <Stat
                            label="Paylaşma razılığı"
                            value={fmtRate(templates.opt_in_rate)}
                            hint={`${fmtInt(templates.opted_in)} / ${fmtInt(templates.ordered_designs)} sifariş edilən dizayn`}
                        />
                        <Stat
                            label="Təsdiq payı"
                            value={fmtRate(templates.approval_rate)}
                            hint={`${fmtInt(templates.approved)} / ${fmtInt(templates.shared_designs)} paylaşılan dizayn`}
                        />
                    </Tiles>
                </Section>
            </div>
        </>
    );
}

function Section({
    title,
    description,
    children,
}: {
    title: string;
    description: string;
    children: ReactNode;
}) {
    return (
        <section className="space-y-4">
            <div>
                <h3 className="text-base font-medium">{title}</h3>
                <p className="text-sm text-muted-foreground">{description}</p>
            </div>
            {children}
        </section>
    );
}

function Tiles({ children }: { children: ReactNode }) {
    return (
        <div className="grid grid-cols-2 gap-3 md:grid-cols-3 xl:grid-cols-5">
            {children}
        </div>
    );
}

function Stat({
    label,
    value,
    hint,
}: {
    label: string;
    value: string;
    hint?: string;
}) {
    return (
        <div className="rounded-xl border border-sidebar-border/70 p-4 dark:border-sidebar-border">
            <div className="text-sm text-muted-foreground">{label}</div>
            <div className="mt-1 text-2xl font-semibold tracking-tight tabular-nums">
                {value}
            </div>
            {hint && (
                <div className="mt-1 text-xs text-muted-foreground tabular-nums">
                    {hint}
                </div>
            )}
        </div>
    );
}

/**
 * Horizontal bars, one series: widths relative to the first step, labels
 * in text colours, the whole row is the hover target.
 */
function Funnel({
    steps,
}: {
    steps: { label: string; value: number; rate: Rate }[];
}) {
    const max = Math.max(1, ...steps.map((s) => s.value));

    return (
        <div className="space-y-2" role="list">
            {steps.map((step, i) => {
                const pct = (step.value / max) * 100;

                return (
                    <Tooltip key={step.label}>
                        <TooltipTrigger asChild>
                            <div
                                role="listitem"
                                tabIndex={0}
                                className="grid grid-cols-[9rem_1fr_7rem] items-center gap-3 rounded-md px-1 py-1 outline-none hover:bg-muted/50 focus-visible:ring-2 focus-visible:ring-ring"
                            >
                                <span className="truncate text-sm">
                                    {step.label}
                                </span>
                                <div className="h-6">
                                    {step.value > 0 && (
                                        <div
                                            className="h-full rounded-r-[4px] bg-[#0077A8] dark:bg-[#1F9FD6]"
                                            style={{
                                                width: `max(${pct}%, 2px)`,
                                            }}
                                        />
                                    )}
                                </div>
                                <span className="text-right text-sm tabular-nums">
                                    <span className="font-medium">
                                        {fmtInt(step.value)}
                                    </span>
                                    {i > 0 && (
                                        <span className="ml-2 text-muted-foreground">
                                            {fmtRate(step.rate)}
                                        </span>
                                    )}
                                </span>
                            </div>
                        </TooltipTrigger>
                        <TooltipContent side="top">
                            {step.label}: {fmtInt(step.value)}
                            {i > 0 &&
                                ` · ${steps[i - 1].label.toLowerCase()} addımından ${fmtRate(step.rate)}`}
                        </TooltipContent>
                    </Tooltip>
                );
            })}
        </div>
    );
}
