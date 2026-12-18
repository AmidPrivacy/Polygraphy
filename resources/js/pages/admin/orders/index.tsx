import { Head, Link, router } from '@inertiajs/react';
import { Search } from 'lucide-react';
import type { FormEvent } from 'react';
import {
    PAYMENT_METHOD,
    PAYMENT_STATUS,
    ORDER_STATUS,
    formatAzn,
    formatDateTime,
} from '@/components/admin/labels';
import { Pagination } from '@/components/admin/pagination';
import {
    OrderStatusBadge,
    PaymentStatusBadge,
} from '@/components/admin/status-badges';
import Heading from '@/components/heading';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { index, show } from '@/routes/admin/orders';
import type { AdminOrder, Paginated } from '@/types/admin';

type Filters = Partial<
    Record<
        | 'status'
        | 'payment_status'
        | 'payment_method'
        | 'search'
        | 'from'
        | 'to',
        string
    >
>;

const selectClass =
    'h-9 rounded-md border border-input bg-transparent px-2 text-sm shadow-xs outline-none focus-visible:ring-[3px] focus-visible:ring-ring/50';

export default function OrdersIndex({
    orders,
    filters,
}: {
    orders: Paginated<AdminOrder>;
    filters: Filters;
}) {
    // Filters live in the URL, so reloading or sharing the link keeps them.
    const apply = (e: FormEvent<HTMLFormElement>) => {
        e.preventDefault();
        const query = Object.fromEntries(
            [...new FormData(e.currentTarget).entries()].filter(
                ([, v]) => v !== '',
            ),
        );
        router.get(index.url(), query, { preserveState: true });
    };
    const hasFilters = Object.values(filters).some(Boolean);

    return (
        <>
            <Head title="Sifarişlər" />
            <div className="space-y-6 p-4">
                <Heading
                    title="Sifarişlər"
                    description="Ödənişləri yoxlayın, sifarişləri təsdiqləyin və çap mərhələləri üzrə irəlilədin."
                />

                <form
                    onSubmit={apply}
                    className="flex flex-wrap items-end gap-3"
                    // Re-mount when the URL filters change (məs. «Təmizlə»), resetting the fields.
                    key={JSON.stringify(filters)}
                >
                    <div className="grid min-w-56 flex-1 gap-1.5">
                        <Label htmlFor="search">Axtarış</Label>
                        <Input
                            id="search"
                            name="search"
                            defaultValue={filters.search}
                            placeholder="Sifariş nömrəsi, ad, telefon və ya e-poçt"
                        />
                    </div>
                    <FilterSelect
                        name="status"
                        label="Status"
                        value={filters.status}
                        options={ORDER_STATUS}
                    />
                    <FilterSelect
                        name="payment_status"
                        label="Ödəniş"
                        value={filters.payment_status}
                        options={PAYMENT_STATUS}
                    />
                    <FilterSelect
                        name="payment_method"
                        label="Ödəniş üsulu"
                        value={filters.payment_method}
                        options={PAYMENT_METHOD}
                    />
                    <div className="grid gap-1.5">
                        <Label htmlFor="from">Tarixdən</Label>
                        <Input
                            id="from"
                            name="from"
                            type="date"
                            defaultValue={filters.from}
                        />
                    </div>
                    <div className="grid gap-1.5">
                        <Label htmlFor="to">Tarixədək</Label>
                        <Input
                            id="to"
                            name="to"
                            type="date"
                            defaultValue={filters.to}
                        />
                    </div>
                    <Button type="submit">
                        <Search /> Süz
                    </Button>
                    {hasFilters && (
                        <Button variant="ghost" asChild>
                            <Link href={index.url()}>Təmizlə</Link>
                        </Button>
                    )}
                </form>

                <div className="overflow-x-auto rounded-xl border border-sidebar-border/70 dark:border-sidebar-border">
                    <table className="w-full text-sm">
                        <thead className="bg-muted/50 text-left text-xs text-muted-foreground">
                            <tr>
                                <th className="px-4 py-2 font-medium">
                                    Sifariş
                                </th>
                                <th className="px-4 py-2 font-medium">
                                    Müştəri
                                </th>
                                <th className="px-4 py-2 text-right font-medium">
                                    Cəmi
                                </th>
                                <th className="px-4 py-2 font-medium">
                                    Ödəniş
                                </th>
                                <th className="px-4 py-2 font-medium">
                                    Status
                                </th>
                            </tr>
                        </thead>
                        <tbody>
                            {orders.data.map((order) => (
                                <tr
                                    key={order.id}
                                    className="border-t border-border hover:bg-muted/30"
                                >
                                    <td className="px-4 py-3">
                                        <Link
                                            href={show(order.id)}
                                            className="font-medium underline-offset-4 hover:underline"
                                        >
                                            {order.order_number}
                                        </Link>
                                        <div className="text-xs text-muted-foreground">
                                            {formatDateTime(order.created_at)}
                                        </div>
                                    </td>
                                    <td className="px-4 py-3">
                                        <div>{order.customer_name}</div>
                                        <div className="text-xs text-muted-foreground">
                                            {order.customer_phone}
                                        </div>
                                    </td>
                                    <td className="px-4 py-3 text-right tabular-nums">
                                        {formatAzn(order.total_price_azn)}
                                    </td>
                                    <td className="space-y-1 px-4 py-3">
                                        <PaymentStatusBadge
                                            status={order.payment_status}
                                        />
                                        <div className="text-xs text-muted-foreground">
                                            {
                                                PAYMENT_METHOD[
                                                    order.payment_method
                                                ]
                                            }
                                        </div>
                                    </td>
                                    <td className="px-4 py-3">
                                        <OrderStatusBadge
                                            status={order.status}
                                        />
                                    </td>
                                </tr>
                            ))}
                            {orders.data.length === 0 && (
                                <tr>
                                    <td
                                        colSpan={5}
                                        className="px-4 py-10 text-center text-muted-foreground"
                                    >
                                        {hasFilters
                                            ? 'Bu filtrlərə uyğun sifariş yoxdur.'
                                            : 'Hələ sifariş yoxdur.'}
                                    </td>
                                </tr>
                            )}
                        </tbody>
                    </table>
                </div>

                <Pagination page={orders} />
            </div>
        </>
    );
}

function FilterSelect({
    name,
    label,
    value,
    options,
}: {
    name: string;
    label: string;
    value: string | undefined;
    options: Record<string, string>;
}) {
    return (
        <div className="grid gap-1.5">
            <Label htmlFor={name}>{label}</Label>
            <select
                id={name}
                name={name}
                defaultValue={value ?? ''}
                className={selectClass}
            >
                <option value="">Hamısı</option>
                {Object.entries(options).map(([v, text]) => (
                    <option key={v} value={v}>
                        {text}
                    </option>
                ))}
            </select>
        </div>
    );
}

OrdersIndex.layout = {
    breadcrumbs: [{ title: 'Sifarişlər', href: index() }],
};
