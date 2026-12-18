import { Head, Link } from '@inertiajs/react';
import {
    BarChart3,
    CheckCircle2,
    LayoutTemplate,
    Palette,
    Printer,
    Truck,
    Wallet,
} from 'lucide-react';
import type { LucideIcon } from 'lucide-react';
import { formatAzn, formatDateTime } from '@/components/admin/labels';
import {
    OrderStatusBadge,
    PaymentStatusBadge,
} from '@/components/admin/status-badges';
import Heading from '@/components/heading';
import { Button } from '@/components/ui/button';
import { dashboard, editor } from '@/routes';
import { metrics } from '@/routes/admin';
import {
    index as ordersIndex,
    show as orderShow,
} from '@/routes/admin/orders';
import { index as templatesIndex } from '@/routes/admin/templates';
import type { OrderStatus, PaymentStatus } from '@/types/admin';

type Printshop = {
    queues: {
        verify_payment: number;
        to_confirm: number;
        in_production: number;
        ready_to_ship: number;
        templates_to_review: number;
    };
    recent_orders: {
        id: number;
        order_number: string;
        customer_name: string;
        product: string;
        total_price_azn: string;
        status: OrderStatus;
        payment_status: PaymentStatus;
        created_at: string | null;
    }[];
};

export default function Dashboard({
    printshop,
}: {
    printshop: Printshop | null;
}) {
    return (
        <>
            <Head title="Panel" />
            <div className="space-y-8 p-4">
                {printshop ? (
                    <PrintshopDashboard printshop={printshop} />
                ) : (
                    <CustomerDashboard />
                )}
            </div>
        </>
    );
}

function PrintshopDashboard({ printshop }: { printshop: Printshop }) {
    const { queues, recent_orders: orders } = printshop;

    return (
        <>
            <Heading
                title="Mətbəə paneli"
                description="Bu gün nə gözləyir: ödəniş yoxlaması, təsdiq, istehsal, göndərmə və şablon yoxlanışı."
            />

            <section
                aria-label="Gözləyən işlər"
                className="grid grid-cols-2 gap-3 md:grid-cols-3 xl:grid-cols-5"
            >
                <Queue
                    icon={Wallet}
                    label="Ödəniş yoxlanışı"
                    hint="Kartdan karta köçürmələr"
                    count={queues.verify_payment}
                    href={ordersIndex({
                        query: { payment_status: 'pending_verification' },
                    })}
                />
                <Queue
                    icon={CheckCircle2}
                    label="Təsdiq gözləyir"
                    hint="Nağd və ya ödənilmiş"
                    count={queues.to_confirm}
                    href={ordersIndex({
                        query: { status: 'pending_confirmation' },
                    })}
                />
                <Queue
                    icon={Printer}
                    label="İstehsalda"
                    hint="Təsdiqlənib və çapda"
                    count={queues.in_production}
                    href={ordersIndex({ query: { status: 'printing' } })}
                />
                <Queue
                    icon={Truck}
                    label="Göndərməyə hazır"
                    hint="Hazırdır"
                    count={queues.ready_to_ship}
                    href={ordersIndex({ query: { status: 'ready' } })}
                />
                <Queue
                    icon={LayoutTemplate}
                    label="Şablon yoxlanışı"
                    hint="Paylaşılan dizaynlar"
                    count={queues.templates_to_review}
                    href={templatesIndex({ query: { status: 'pending' } })}
                />
            </section>

            <section className="space-y-3">
                <div className="flex items-center justify-between gap-4">
                    <h3 className="text-base font-medium">Son sifarişlər</h3>
                    <div className="flex gap-2">
                        <Button size="sm" variant="ghost" asChild>
                            <Link href={metrics()}>
                                <BarChart3 /> Göstəricilər
                            </Link>
                        </Button>
                        <Button size="sm" variant="outline" asChild>
                            <Link href={ordersIndex()}>Bütün sifarişlər</Link>
                        </Button>
                    </div>
                </div>

                <div className="overflow-x-auto rounded-xl border border-sidebar-border/70 dark:border-sidebar-border">
                    <table className="w-full text-sm">
                        <thead className="bg-muted/50 text-left text-muted-foreground">
                            <tr>
                                <th className="px-4 py-2 font-medium">
                                    Sifariş
                                </th>
                                <th className="px-4 py-2 font-medium">
                                    Müştəri
                                </th>
                                <th className="px-4 py-2 font-medium">
                                    Məhsul
                                </th>
                                <th className="px-4 py-2 text-right font-medium">
                                    Məbləğ
                                </th>
                                <th className="px-4 py-2 font-medium">
                                    Ödəniş
                                </th>
                                <th className="px-4 py-2 font-medium">
                                    Status
                                </th>
                                <th className="px-4 py-2 font-medium">
                                    Tarix
                                </th>
                            </tr>
                        </thead>
                        <tbody>
                            {orders.map((order) => (
                                <tr
                                    key={order.id}
                                    className="border-t hover:bg-muted/30"
                                >
                                    <td className="px-4 py-2 font-medium">
                                        <Link
                                            href={orderShow(order.id)}
                                            className="underline-offset-4 hover:underline"
                                        >
                                            {order.order_number}
                                        </Link>
                                    </td>
                                    <td className="px-4 py-2">
                                        {order.customer_name}
                                    </td>
                                    <td className="px-4 py-2">
                                        {order.product}
                                    </td>
                                    <td className="px-4 py-2 text-right tabular-nums">
                                        {formatAzn(order.total_price_azn)}
                                    </td>
                                    <td className="px-4 py-2">
                                        <PaymentStatusBadge
                                            status={order.payment_status}
                                        />
                                    </td>
                                    <td className="px-4 py-2">
                                        <OrderStatusBadge
                                            status={order.status}
                                        />
                                    </td>
                                    <td className="px-4 py-2 whitespace-nowrap text-muted-foreground">
                                        {formatDateTime(order.created_at)}
                                    </td>
                                </tr>
                            ))}
                            {orders.length === 0 && (
                                <tr>
                                    <td
                                        colSpan={7}
                                        className="px-4 py-10 text-center text-muted-foreground"
                                    >
                                        Hələ sifariş yoxdur. Müştəri sifariş
                                        verəndə burada görünəcək.
                                    </td>
                                </tr>
                            )}
                        </tbody>
                    </table>
                </div>
            </section>
        </>
    );
}

function Queue({
    icon: Icon,
    label,
    hint,
    count,
    href,
}: {
    icon: LucideIcon;
    label: string;
    hint: string;
    count: number;
    href: ReturnType<typeof ordersIndex>;
}) {
    return (
        <Link
            href={href}
            className="group rounded-xl border border-sidebar-border/70 p-4 transition-colors hover:bg-muted/40 focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none dark:border-sidebar-border"
        >
            <div className="flex items-center gap-2 text-sm text-muted-foreground">
                <Icon className="size-4" aria-hidden />
                {label}
            </div>
            <div
                className={
                    count > 0
                        ? 'mt-1 text-2xl font-semibold tabular-nums'
                        : 'mt-1 text-2xl font-semibold text-muted-foreground tabular-nums'
                }
            >
                {count}
            </div>
            <div className="mt-1 text-xs text-muted-foreground">
                {count > 0 ? hint : 'Gözləyən iş yoxdur'}
            </div>
        </Link>
    );
}

function CustomerDashboard() {
    return (
        <div className="mx-auto max-w-xl space-y-6 py-10 text-center">
            <Palette className="mx-auto size-10 text-muted-foreground" />
            <Heading
                title="Xoş gəlmisiniz!"
                description="Vizit kartı və ya flayer dizaynını redaktorda yaradın, AI ilə maket alın və sifariş verin."
            />
            <Button asChild>
                <Link href={editor()}>Dizayna başla</Link>
            </Button>
        </div>
    );
}

Dashboard.layout = {
    breadcrumbs: [
        {
            title: 'Panel',
            href: dashboard(),
        },
    ],
};
