<?php

namespace App\Enums;

enum PaymentMethod: string
{
    case CardToCard = 'card_to_card';
    case Terminal = 'terminal';
    case Cash = 'cash';

    public function labelAz(): string
    {
        return match ($this) {
            self::CardToCard => 'Kartdan karta',
            self::Terminal => 'Terminal',
            self::Cash => 'Nağd',
        };
    }

    /**
     * Payment status of a new order: a card-to-card customer transfers at checkout, so the
     * order waits for that transfer to be checked; terminal and cash are paid later.
     */
    public function initialPaymentStatus(): PaymentStatus
    {
        return match ($this) {
            self::CardToCard => PaymentStatus::PendingVerification,
            self::Terminal, self::Cash => PaymentStatus::Unpaid,
        };
    }

    /** Card-to-card and terminal orders must be paid before they can be confirmed; cash is paid on delivery. */
    public function requiresPaymentBeforeConfirmation(): bool
    {
        return match ($this) {
            self::CardToCard, self::Terminal => true,
            self::Cash => false,
        };
    }
}
