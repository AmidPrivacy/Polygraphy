<?php

namespace App\Enums;

enum OrderStatus: string
{
    case PendingConfirmation = 'pending_confirmation';
    case Confirmed = 'confirmed';
    case Printing = 'printing';
    case Ready = 'ready';
    case Shipped = 'shipped';
    case Cancelled = 'cancelled';

    public function labelAz(): string
    {
        return match ($this) {
            self::PendingConfirmation => 'Təsdiq gözləyir',
            self::Confirmed => 'Təsdiqlənib',
            self::Printing => 'Çap olunur',
            self::Ready => 'Hazırdır',
            self::Shipped => 'Göndərilib',
            self::Cancelled => 'Ləğv edilib',
        };
    }

    /** The production step after this one; null at the end and for cancelled orders. */
    public function next(): ?self
    {
        return match ($this) {
            self::PendingConfirmation => self::Confirmed,
            self::Confirmed => self::Printing,
            self::Printing => self::Ready,
            self::Ready => self::Shipped,
            self::Shipped, self::Cancelled => null,
        };
    }

    /** Orders can be cancelled until they have been shipped. */
    public function isCancellable(): bool
    {
        return match ($this) {
            self::PendingConfirmation, self::Confirmed, self::Printing, self::Ready => true,
            self::Shipped, self::Cancelled => false,
        };
    }
}
