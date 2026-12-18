<?php

namespace App\Enums;

enum OrderEventType: string
{
    case Placed = 'placed';
    case Confirmed = 'confirmed';
    case StatusChanged = 'status_changed';
    case PaymentPendingVerification = 'payment_pending_verification';
    case MarkedPaid = 'marked_paid';
    case PaymentUndone = 'payment_undone';
    case Cancelled = 'cancelled';
    case Reopened = 'reopened';
    case PrintFileGenerated = 'print_file_generated';
}
