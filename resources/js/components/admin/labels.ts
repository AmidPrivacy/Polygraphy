import type { OrderStatus, PaymentMethod, PaymentStatus } from '@/types/admin';

// Admin UI text is Azerbaijani; status names match the server's labelAz().

export const ORDER_STATUS: Record<OrderStatus, string> = {
    pending_confirmation: 'Təsdiq gözləyir',
    confirmed: 'Təsdiqlənib',
    printing: 'Çap olunur',
    ready: 'Hazırdır',
    shipped: 'Göndərilib',
    cancelled: 'Ləğv edilib',
};

export const PAYMENT_STATUS: Record<PaymentStatus, string> = {
    unpaid: 'Ödənilməyib',
    pending_verification: 'Yoxlanış gözləyir',
    paid: 'Ödənilib',
};

export const PAYMENT_METHOD: Record<PaymentMethod, string> = {
    card_to_card: 'Kartdan karta',
    terminal: 'Terminal',
    cash: 'Nağd',
};

export const EVENT_TYPE: Record<string, string> = {
    placed: 'Sifariş verildi',
    confirmed: 'Təsdiqləndi',
    status_changed: 'Status dəyişdi',
    payment_pending_verification: 'Ödəniş yoxlanışa göndərildi',
    marked_paid: 'Ödənildi kimi qeyd edildi',
    payment_undone: 'Ödəniş geri alındı',
    cancelled: 'Ləğv edildi',
    reopened: 'Yenidən açıldı',
    print_file_generated: 'Çap faylı hazırlandı',
};

/** Order fields that appear in the history's changes. */
const FIELD: Record<string, string> = {
    status: 'Status',
    payment_status: 'Ödəniş',
    paid_at: 'Ödəniş tarixi',
    confirmed_at: 'Təsdiq tarixi',
    printed_at: 'Çap tarixi',
    shipped_at: 'Göndərilmə tarixi',
    cancelled_at: 'Ləğv tarixi',
    cancellation_reason: 'Ləğv səbəbi',
    print_file_path: 'Çap faylı',
};

export const fieldLabel = (field: string) => FIELD[field] ?? field;

/** A changed value as text: status names translated, dates formatted. */
export function fieldValue(field: string, value: unknown): string {
    if (value === null || value === undefined || value === '') {
        return '—';
    }
    if (typeof value === 'string') {
        if (field === 'status' && value in ORDER_STATUS) {
            return ORDER_STATUS[value as OrderStatus];
        }
        if (field === 'payment_status' && value in PAYMENT_STATUS) {
            return PAYMENT_STATUS[value as PaymentStatus];
        }

        return field.endsWith('_at') ? formatDateTime(value) : value;
    }

    return typeof value === 'number' || typeof value === 'boolean'
        ? String(value)
        : JSON.stringify(value);
}

/** 2026-12-09T10:00:00+04:00 → local date and time, Azerbaijani format. */
export const formatDateTime = (iso: string | null) =>
    iso
        ? new Date(iso).toLocaleString('az-AZ', {
              dateStyle: 'medium',
              timeStyle: 'short',
          })
        : '—';

export const formatAzn = (amount: string) => `${amount.replace('.', ',')} ₼`;
