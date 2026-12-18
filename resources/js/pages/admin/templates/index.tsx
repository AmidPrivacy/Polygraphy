import { Head, Link } from '@inertiajs/react';
import { formatDateTime } from '@/components/admin/labels';
import { Pagination } from '@/components/admin/pagination';
import Heading from '@/components/heading';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { cn } from '@/lib/utils';
import { index, show } from '@/routes/admin/templates';
import type { Paginated, Template } from '@/types/admin';

const TABS = [
    { status: undefined, label: 'Hamısı' },
    { status: 'pending', label: 'Yoxlanış gözləyir' },
    { status: 'approved', label: 'Təsdiqlənib' },
] as const;

export default function TemplatesIndex({
    templates,
    filters,
}: {
    templates: Paginated<Template>;
    filters: { status?: 'pending' | 'approved' };
}) {
    return (
        <>
            <Head title="Şablonlar" />
            <div className="space-y-6 p-4">
                <Heading
                    title="Şablonlar"
                    description="Müştərilərin sifariş endirimi üçün paylaşmağa razılıq verdiyi dizaynlar. Dərc etməzdən əvvəl hər birini yoxlayın və şəxsi məlumatları silin."
                />

                <nav className="flex gap-1" aria-label="Şablonları süz">
                    {TABS.map((tab) => (
                        <Button
                            key={tab.label}
                            size="sm"
                            variant={
                                filters.status === tab.status
                                    ? 'secondary'
                                    : 'ghost'
                            }
                            asChild
                        >
                            <Link
                                href={index({
                                    query: tab.status
                                        ? { status: tab.status }
                                        : {},
                                })}
                                preserveScroll
                            >
                                {tab.label}
                            </Link>
                        </Button>
                    ))}
                </nav>

                <div className="overflow-x-auto rounded-xl border border-sidebar-border/70 dark:border-sidebar-border">
                    <table className="w-full text-sm">
                        <thead className="bg-muted/50 text-left text-xs text-muted-foreground">
                            <tr>
                                <th className="px-4 py-2 font-medium">
                                    {' '}
                                    Dizayn{' '}
                                </th>
                                <th className="px-4 py-2 font-medium">
                                    {' '}
                                    Məhsul{' '}
                                </th>
                                <th className="px-4 py-2 font-medium">
                                    {' '}
                                    Paylaşılıb{' '}
                                </th>
                                <th className="px-4 py-2 font-medium">
                                    Status
                                </th>
                                <th className="px-4 py-2" />
                            </tr>
                        </thead>
                        <tbody>
                            {templates.data.map((template) => (
                                <tr
                                    key={template.id}
                                    className="border-t border-border"
                                >
                                    <td className="px-4 py-3">
                                        <div className="font-medium">
                                            {template.title}
                                        </div>
                                        <div className="text-xs text-muted-foreground">
                                            #{template.id}
                                        </div>
                                    </td>
                                    <td className="px-4 py-3">
                                        {template.product ?? '—'}
                                    </td>
                                    <td className="px-4 py-3 text-muted-foreground">
                                        {formatDateTime(template.created_at)}
                                    </td>
                                    <td className="px-4 py-3">
                                        <Badge
                                            variant="secondary"
                                            className={cn(
                                                'border-transparent',
                                                template.template_approved
                                                    ? 'bg-emerald-100 text-emerald-900 dark:bg-emerald-500/20 dark:text-emerald-200'
                                                    : 'bg-amber-100 text-amber-900 dark:bg-amber-500/20 dark:text-amber-200',
                                            )}
                                        >
                                            {template.template_approved
                                                ? 'Təsdiqlənib'
                                                : 'Yoxlanış gözləyir'}
                                        </Badge>
                                    </td>
                                    <td className="px-4 py-3 text-right">
                                        <Button
                                            size="sm"
                                            variant="outline"
                                            asChild
                                        >
                                            <Link href={show(template.id)}>
                                                {template.template_approved
                                                    ? 'Bax'
                                                    : 'Yoxla'}
                                            </Link>
                                        </Button>
                                    </td>
                                </tr>
                            ))}
                            {templates.data.length === 0 && (
                                <tr>
                                    <td
                                        colSpan={5}
                                        className="px-4 py-10 text-center text-muted-foreground"
                                    >
                                        {filters.status === 'pending'
                                            ? 'Yoxlanış gözləyən dizayn yoxdur.'
                                            : 'Hələ paylaşılmış dizayn yoxdur.'}
                                    </td>
                                </tr>
                            )}
                        </tbody>
                    </table>
                </div>

                <Pagination page={templates} />
            </div>
        </>
    );
}

TemplatesIndex.layout = {
    breadcrumbs: [{ title: 'Şablonlar', href: index() }],
};
