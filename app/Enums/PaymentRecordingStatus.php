<?php

namespace App\Enums;

enum PaymentRecordingStatus: string
{
    case Recorded = 'recorded';
    case AwaitingConfirmation = 'awaiting_confirmation';
    case Confirmed = 'confirmed';
    case Rejected = 'rejected';
    case Reversed = 'reversed';

    public function label(): string
    {
        return match ($this) {
            self::Recorded => 'Recorded',
            self::AwaitingConfirmation => 'Awaiting confirmation',
            self::Confirmed => 'Confirmed',
            self::Rejected => 'Rejected',
            self::Reversed => 'Reversed',
        };
    }
}
