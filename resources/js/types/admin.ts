import type { Layout } from '@/editor/types';

export type OrderStatus =
    | 'pending_confirmation'
    | 'confirmed'
    | 'printing'
    | 'ready'
    | 'shipped'
    | 'cancelled';
export type PaymentStatus = 'unpaid' | 'pending_verification' | 'paid';
export type PaymentMethod = 'card_to_card' | 'terminal' | 'cash';

export type AdminOrder = {
    id: number;
    order_number: string;
    design_id: number;
    product_variant_id: number;
    customer_name: string;
    customer_phone: string;
    customer_email: string | null;
    delivery_address: string;
    delivery_note: string | null;
    base_price_azn: string;
    discount_amount_azn: string;
    total_price_azn: string;
    payment_method: PaymentMethod;
    payment_status: PaymentStatus;
    payment_note: string | null;
    paid_at: string | null;
    status: OrderStatus;
    confirmed_at: string | null;
    printed_at: string | null;
    shipped_at: string | null;
    cancelled_at: string | null;
    cancellation_reason: string | null;
    print_file_path: string | null;
    print_file_url: string | null;
    variant?: {
        id: number;
        title: string;
        quantity: number;
        sides: 'single' | 'double';
        product: string | null;
    };
    design?: {
        id: number;
        title: string;
        share_as_template: boolean;
        template_approved: boolean;
    };
    created_at: string;
};

export type OrderEvent = {
    id: number;
    type: string;
    note: string | null;
    changes: Record<string, [unknown, unknown]>;
    user: { id: number; name: string } | null;
    created_at: string;
};

export type Template = {
    id: number;
    title: string;
    product_id: number;
    product?: string;
    template_approved: boolean;
    template_approved_at: string | null;
    template_source_id: number | null;
    template_copy_id?: number | null;
    created_at: string;
};

export type Finding = {
    page: number;
    element_id: string;
    kind: 'image' | 'email' | 'url' | 'handle' | 'phone';
    original: string;
};

export type AdminUser = {
    id: number;
    name: string;
    email: string;
    is_admin: boolean;
    ai_generations: { used: number; limit: number; remaining: number };
    email_verified_at: string | null;
    two_factor_enabled: boolean;
    created_at: string | null;
    is_current_user: boolean;
};

/** A Laravel paginated resource collection. */
export type Paginated<T> = {
    data: T[];
    links: {
        first: string | null;
        last: string | null;
        prev: string | null;
        next: string | null;
    };
    meta: {
        current_page: number;
        last_page: number;
        from: number | null;
        to: number | null;
        total: number;
        per_page: number;
    };
};

export type { Layout };
