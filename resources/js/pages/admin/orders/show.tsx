import { Head, Link, router, usePage } from '@inertiajs/react';
import {
    ArrowLeft,
    Ban,
    Download,
    RefreshCw,
    RotateCcw,
    Undo2,
} from 'lucide-react';
import type { ReactNode } from 'react';
import {
    EVENT_TYPE,
    ORDER_STATUS,
    PAYMENT_METHOD,
    PAYMENT_STATUS,
    fieldLabel,
    fieldValue,
    formatAzn,
    formatDateTime,
} from '@/components/admin/labels';
import { LayoutPreview } from '@/components/admin/layout-preview';
import { ReasonDialog, formText } from '@/components/admin/reason-dialog';
import {
    OrderStatusBadge,
    PaymentStatusBadge,
} from '@/components/admin/status-badges';
import AlertError from '@/components/alert-error';
import { Button } from '@/components/ui/button';
import {
    Card,
    CardContent,
    CardDescription,
    CardHeader,
    CardTitle,
} from '@/components/ui/card';
import { Label } from '@/components/ui/label';
import {
    cancel,
    index,
    paymentStatus,
    reopen,
    show,
    status,
    undoPayment,
} from '@/routes/admin/orders';
import type {
    AdminOrder,
    Layout,
    OrderEvent,
    OrderStatus,
} from '@/types/admin';

type NextStep = { to: OrderStatus; label: string; blocked?: string };

/** The one production step this order can take now, and why it may be blocked. */
function nextStep(order: AdminOrder): NextStep | null {
    const prepaid = order.payment_method !== 'cash';

    switch (order.status) {
        case 'pending_confirmation':
            return {
                to: 'confirmed',
                label: 'Sifarişi təsdiqlə',
                blocked:
                    prepaid && order.payment_status !== 'paid'
                        ? `«${PAYMENT_METHOD[order.payment_method]}» sifarişləri ödəniş «Ödənilib» kimi qeyd edildikdən sonra təsdiqlənir.`
                        : undefined,
            };
        case 'confirmed':
            return {
                to: 'printing',
                label: 'Çapa başla',
                blocked: order.print_file_url
                    ? undefined
                    : 'Çap faylı hələ hazırlanır; bir azdan səhifəni yeniləyin.',
            };
        case 'printing':
            return { to: 'ready', label: 'Hazırdır kimi qeyd et' };
        case 'ready':
            return { to: 'shipped', label: 'Göndərildi kimi qeyd et' };
        default:
            return null;
    }
}

const post = (
    url: string,
    data: Record<string, string> = {},
    done?: () => void,
) => router.post(url, data, { preserveScroll: true, onFinish: done });

export default function OrderShow({
    order,
    layout,
    events,
}: {
    order: AdminOrder;
    layout: Layout | null;
    events: OrderEvent[];
}) {
    const { errors } = usePage().props;
    const errorList = Object.values(errors ?? {});
    const step = nextStep(order);
    const cancelled = order.status === 'cancelled';
    const prepaid = order.payment_method !== 'cash';
    // Mirrors the server: a prepaid order's payment is fixed once it has been confirmed.
    const canUndoPayment =
        order.payment_status === 'paid' &&
        (!prepaid ||
            ['pending_confirmation', 'cancelled'].includes(order.status));

    return (
        <>
            <Head title={order.order_number} />
            <div className="space-y-6 p-4">
                <div className="flex flex-wrap items-start justify-between gap-4">
                    <div className="space-y-1">
                        <Link
                            href={index()}
                            className="inline-flex items-center gap-1 text-sm text-muted-foreground hover:text-foreground"
                        >
                            <ArrowLeft className="size-4" /> Sifarişlər
                        </Link>
                        <h1 className="text-xl font-semibold tracking-tight">
                            {order.order_number}
                        </h1>
                        <div className="flex flex-wrap items-center gap-2 text-sm text-muted-foreground">
                            <OrderStatusBadge status={order.status} />
                            <PaymentStatusBadge status={order.payment_status} />
                            <span>
                                Verilib: {formatDateTime(order.created_at)}
                            </span>
                        </div>
                    </div>
                    <div className="flex flex-wrap gap-2">
                        <Button
                            variant="outline"
                            onClick={() =>
                                router.reload({ only: ['order', 'events'] })
                            }
                        >
                            <RefreshCw /> Yenilə
                        </Button>
                        {order.print_file_url && (
                            <Button variant="outline" asChild>
                                {/* A file download, not an Inertia visit. */}
                                <a href={order.print_file_url}>
                                    <Download /> Çap PDF-i
                                </a>
                            </Button>
                        )}
                    </div>
                </div>

                {errorList.length > 0 && (
                    <AlertError
                        errors={errorList}
                        title="Əməliyyat alınmadı."
                    />
                )}

                <div className="grid gap-4 lg:grid-cols-2">
                    <Card>
                        <CardHeader>
                            <CardTitle>İstehsal</CardTitle>
                            <CardDescription>
                                {cancelled
                                    ? `Ləğv edilib ${formatDateTime(order.cancelled_at)}: ${order.cancellation_reason ?? ''}`
                                    : ORDER_STATUS[order.status]}
                            </CardDescription>
                        </CardHeader>
                        <CardContent className="space-y-3">
                            {step && (
                                <div className="space-y-1.5">
                                    <Button
                                        disabled={step.blocked !== undefined}
                                        onClick={() =>
                                            post(status.url(order.id), {
                                                status: step.to,
                                            })
                                        }
                                    >
                                        {step.label}
                                    </Button>
                                    {step.blocked && (
                                        <p className="text-sm text-muted-foreground">
                                            {step.blocked}
                                        </p>
                                    )}
                                </div>
                            )}
                            <Timeline order={order} />
                            <div className="flex flex-wrap gap-2 pt-1">
                                {!cancelled && order.status !== 'shipped' && (
                                    <ReasonDialog
                                        trigger={
                                            <Button
                                                variant="outline"
                                                className="text-destructive"
                                            >
                                                <Ban /> Sifarişi ləğv et
                                            </Button>
                                        }
                                        title={`${order.order_number} ləğv edilsin?`}
                                        description="Ödəniş olduğu kimi qalır: ödənilmiş sifarişin pulunu sistemdən kənarda qaytarın, sonra ödənişi geri alın."
                                        confirmLabel="Ləğv et"
                                        destructive
                                        onConfirm={(reason, _form, done) =>
                                            post(
                                                cancel.url(order.id),
                                                { reason },
                                                done,
                                            )
                                        }
                                    />
                                )}
                                {cancelled && (
                                    <ReasonDialog
                                        trigger={
                                            <Button variant="outline">
                                                <RotateCcw /> Sifarişi yenidən
                                                aç
                                            </Button>
                                        }
                                        title={`${order.order_number} yenidən açılsın?`}
                                        description="Sifariş yenidən «Təsdiq gözləyir» statusuna qayıdır; yenidən təsdiqləndikdə çap faylı təzədən hazırlanır."
                                        confirmLabel="Yenidən aç"
                                        required={false}
                                        onConfirm={(reason, _form, done) =>
                                            post(
                                                reopen.url(order.id),
                                                reason ? { reason } : {},
                                                done,
                                            )
                                        }
                                    />
                                )}
                            </div>
                        </CardContent>
                    </Card>

                    <Card>
                        <CardHeader>
                            <CardTitle>Ödəniş</CardTitle>
                            <CardDescription>
                                {PAYMENT_METHOD[order.payment_method]} ·{' '}
                                {PAYMENT_STATUS[order.payment_status]}
                                {order.paid_at &&
                                    ` ${formatDateTime(order.paid_at)}`}
                            </CardDescription>
                        </CardHeader>
                        <CardContent className="space-y-3">
                            <dl className="grid grid-cols-[auto_1fr] gap-x-6 gap-y-1 text-sm">
                                <Dt>Qiymət</Dt>
                                <Dd>{formatAzn(order.base_price_azn)}</Dd>
                                <Dt>Şablon endirimi</Dt>
                                <Dd>
                                    {order.discount_amount_azn === '0.00'
                                        ? '—'
                                        : `−${formatAzn(order.discount_amount_azn)}`}
                                </Dd>
                                <Dt>Cəmi</Dt>
                                <Dd className="font-semibold">
                                    {formatAzn(order.total_price_azn)}
                                </Dd>
                                {order.payment_note && (
                                    <>
                                        <Dt>Müştərinin qeydi</Dt>
                                        <Dd>{order.payment_note}</Dd>
                                    </>
                                )}
                            </dl>
                            {!cancelled && (
                                <div className="flex flex-wrap gap-2">
                                    {order.payment_status === 'unpaid' && (
                                        <Button
                                            variant="outline"
                                            onClick={() =>
                                                post(
                                                    paymentStatus.url(order.id),
                                                    {
                                                        payment_status:
                                                            'pending_verification',
                                                    },
                                                )
                                            }
                                        >
                                            Yoxlanışa göndər
                                        </Button>
                                    )}
                                    {order.payment_status !== 'paid' && (
                                        <Button
                                            onClick={() =>
                                                post(
                                                    paymentStatus.url(order.id),
                                                    {
                                                        payment_status: 'paid',
                                                    },
                                                )
                                            }
                                        >
                                            Ödənildi kimi qeyd et
                                        </Button>
                                    )}
                                </div>
                            )}
                            {canUndoPayment && (
                                <ReasonDialog
                                    trigger={
                                        <Button variant="outline">
                                            <Undo2 /> Ödənişi geri al
                                        </Button>
                                    }
                                    title="Ödəniş geri alınsın?"
                                    description="Səhvən qeyd edilmiş ödəniş üçün. Səbəb sifarişin tarixçəsində saxlanılır."
                                    confirmLabel="Geri al"
                                    onConfirm={(reason, form, done) =>
                                        post(
                                            undoPayment.url(order.id),
                                            {
                                                reason,
                                                payment_status: formText(
                                                    form,
                                                    'payment_status',
                                                ),
                                            },
                                            done,
                                        )
                                    }
                                >
                                    <div className="grid gap-1.5">
                                        <Label htmlFor="payment_status">
                                            Ödəniş statusu
                                        </Label>
                                        <select
                                            id="payment_status"
                                            name="payment_status"
                                            className="h-9 rounded-md border border-input bg-transparent px-2 text-sm"
                                        >
                                            <option value="unpaid">
                                                {PAYMENT_STATUS.unpaid}
                                            </option>
                                            <option value="pending_verification">
                                                {
                                                    PAYMENT_STATUS.pending_verification
                                                }
                                            </option>
                                        </select>
                                    </div>
                                </ReasonDialog>
                            )}
                        </CardContent>
                    </Card>

                    <Card>
                        <CardHeader>
                            <CardTitle>Müştəri və çatdırılma</CardTitle>
                        </CardHeader>
                        <CardContent>
                            <dl className="grid grid-cols-[auto_1fr] gap-x-6 gap-y-1 text-sm">
                                <Dt>Ad</Dt>
                                <Dd>{order.customer_name}</Dd>
                                <Dt>Telefon</Dt>
                                <Dd>
                                    <a
                                        className="underline-offset-4 hover:underline"
                                        href={`tel:${order.customer_phone.replace(/[^\d+]/g, '')}`}
                                    >
                                        {order.customer_phone}
                                    </a>
                                </Dd>
                                <Dt>E-poçt</Dt>
                                <Dd>{order.customer_email ?? '—'}</Dd>
                                <Dt>Ünvan</Dt>
                                <Dd className="whitespace-pre-line">
                                    {order.delivery_address}
                                </Dd>
                                {order.delivery_note && (
                                    <>
                                        <Dt>Çatdırılma qeydi</Dt>
                                        <Dd className="whitespace-pre-line">
                                            {order.delivery_note}
                                        </Dd>
                                    </>
                                )}
                            </dl>
                        </CardContent>
                    </Card>

                    <Card>
                        <CardHeader>
                            <CardTitle>Məhsul</CardTitle>
                        </CardHeader>
                        <CardContent>
                            <dl className="grid grid-cols-[auto_1fr] gap-x-6 gap-y-1 text-sm">
                                <Dt>Məhsul</Dt>
                                <Dd>{order.variant?.product ?? '—'}</Dd>
                                <Dt>Variant</Dt>
                                <Dd>{order.variant?.title ?? '—'}</Dd>
                                <Dt>Dizayn</Dt>
                                <Dd>
                                    {order.design
                                        ? `${order.design.title} (#${order.design.id})`
                                        : '—'}
                                </Dd>
                                <Dt>Şablon kimi paylaşım</Dt>
                                <Dd>
                                    {order.design?.share_as_template
                                        ? order.design.template_approved
                                            ? 'Bəli, təsdiqlənib'
                                            : 'Bəli, yoxlanış gözləyir'
                                        : 'Xeyr'}
                                </Dd>
                            </dl>
                        </CardContent>
                    </Card>
                </div>

                {layout && (
                    <Card>
                        <CardHeader>
                            <CardTitle>Sifariş edilmiş dizayn</CardTitle>
                            <CardDescription>
                                Göy: kəsim xətti. Yaşıl: təhlükəsiz zona. Əsas
                                istinad çap PDF-idir.
                            </CardDescription>
                        </CardHeader>
                        <CardContent>
                            <LayoutPreview
                                layout={layout}
                                className="max-w-3xl"
                            />
                        </CardContent>
                    </Card>
                )}

                <Card>
                    <CardHeader>
                        <CardTitle>Tarixçə</CardTitle>
                    </CardHeader>
                    <CardContent>
                        <History events={events} />
                    </CardContent>
                </Card>
            </div>
        </>
    );
}

function Timeline({ order }: { order: AdminOrder }) {
    const steps: [string, string | null][] = [
        ['Təsdiq', order.confirmed_at],
        ['Çap', order.printed_at],
        ['Göndərilmə', order.shipped_at],
    ];

    return (
        <ol className="flex flex-wrap gap-x-6 gap-y-1 text-sm">
            {steps.map(([label, at]) => (
                <li key={label} className={at ? '' : 'text-muted-foreground'}>
                    {label}: {formatDateTime(at)}
                </li>
            ))}
        </ol>
    );
}

function History({ events }: { events: OrderEvent[] }) {
    if (events.length === 0) {
        return (
            <p className="text-sm text-muted-foreground">
                Hələ tarixçə yoxdur.
            </p>
        );
    }

    return (
        <ol className="space-y-4">
            {[...events].reverse().map((event) => (
                <li key={event.id} className="border-l-2 border-border pl-4">
                    <div className="flex flex-wrap items-baseline gap-x-2 text-sm">
                        <span className="font-medium">
                            {EVENT_TYPE[event.type] ?? event.type}
                        </span>
                        <span className="text-muted-foreground">
                            {formatDateTime(event.created_at)} ·{' '}
                            {event.user?.name ?? 'Sistem'}
                        </span>
                    </div>
                    {event.note && (
                        <p className="mt-1 text-sm whitespace-pre-line">
                            {event.note}
                        </p>
                    )}
                    {Object.keys(event.changes).length > 0 && (
                        <ul className="mt-1 space-y-0.5 text-xs text-muted-foreground">
                            {Object.entries(event.changes).map(
                                ([field, [from, to]]) => (
                                    <li key={field}>
                                        {fieldLabel(field)}:{' '}
                                        {fieldValue(field, from)} →{' '}
                                        {fieldValue(field, to)}
                                    </li>
                                ),
                            )}
                        </ul>
                    )}
                </li>
            ))}
        </ol>
    );
}

const Dt = ({ children }: { children: ReactNode }) => (
    <dt className="text-muted-foreground">{children}</dt>
);
const Dd = ({
    children,
    className,
}: {
    children: ReactNode;
    className?: string;
}) => <dd className={className}>{children}</dd>;

OrderShow.layout = (props: { order: AdminOrder }) => ({
    breadcrumbs: [
        { title: 'Sifarişlər', href: index() },
        { title: props.order.order_number, href: show(props.order.id) },
    ],
});
