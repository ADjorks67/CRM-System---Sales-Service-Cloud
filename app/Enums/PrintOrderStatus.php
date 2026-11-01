<?php

namespace App\Enums;

enum PrintOrderStatus: string
{
    case NewRequest = 'new_request';
    case UnderReview = 'under_review';
    case NeedsInformation = 'needs_information';
    case AwaitingApproval = 'awaiting_approval';
    case Confirmed = 'confirmed';
    case Production = 'production';
    case ReadyForCollection = 'ready_for_collection';
    case Completed = 'completed';
    case OnHold = 'on_hold';
    case Cancelled = 'cancelled';

    public function label(): string
    {
        return match ($this) {
            self::NewRequest => 'New request',
            self::UnderReview => 'Under review',
            self::NeedsInformation => 'Needs information',
            self::AwaitingApproval => 'Awaiting approval',
            self::Confirmed => 'Confirmed',
            self::Production => 'In production',
            self::ReadyForCollection => 'Ready for collection',
            self::Completed => 'Completed',
            self::OnHold => 'On hold',
            self::Cancelled => 'Cancelled',
        };
    }
}
