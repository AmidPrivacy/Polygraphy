<?php

namespace App\Enums;

enum PaymentStatus: string
{
    case Unpaid = 'unpaid';
    case PendingVerification = 'pending_verification';
    case Paid = 'paid';

    public function labelAz(): string
    {
        return match ($this) {
            self::Unpaid => 'Ödənilməyib',
            self::PendingVerification => 'Yoxlanış gözləyir',
            self::Paid => 'Ödənilib',
        };
    }
}
