import { Badge } from '@/components/ui/badge';
import { cn } from '@/lib/utils';
import type { OrderStatus, PaymentStatus } from '@/types/admin';
import { ORDER_STATUS, PAYMENT_STATUS } from './labels';

const ORDER_TONE: Record<OrderStatus, string> = {
    pending_confirmation:
        'bg-amber-100 text-amber-900 dark:bg-amber-500/20 dark:text-amber-200',
    confirmed: 'bg-sky-100 text-sky-900 dark:bg-sky-500/20 dark:text-sky-200',
    printing:
        'bg-violet-100 text-violet-900 dark:bg-violet-500/20 dark:text-violet-200',
    ready: 'bg-teal-100 text-teal-900 dark:bg-teal-500/20 dark:text-teal-200',
    shipped:
        'bg-emerald-100 text-emerald-900 dark:bg-emerald-500/20 dark:text-emerald-200',
    cancelled: 'bg-muted text-muted-foreground line-through',
};

const PAYMENT_TONE: Record<PaymentStatus, string> = {
    unpaid: 'bg-rose-100 text-rose-900 dark:bg-rose-500/20 dark:text-rose-200',
    pending_verification:
        'bg-amber-100 text-amber-900 dark:bg-amber-500/20 dark:text-amber-200',
    paid: 'bg-emerald-100 text-emerald-900 dark:bg-emerald-500/20 dark:text-emerald-200',
};

export function OrderStatusBadge({ status }: { status: OrderStatus }) {
    return (
        <Badge
            variant="secondary"
            className={cn('border-transparent', ORDER_TONE[status])}
        >
            {ORDER_STATUS[status]}
        </Badge>
    );
}

export function PaymentStatusBadge({ status }: { status: PaymentStatus }) {
    return (
        <Badge
            variant="secondary"
            className={cn('border-transparent', PAYMENT_TONE[status])}
        >
            {PAYMENT_STATUS[status]}
        </Badge>
    );
}
