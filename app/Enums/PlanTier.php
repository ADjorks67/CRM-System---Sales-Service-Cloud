<?php

namespace App\Enums;

enum PlanTier: string
{
    case Starter = 'starter';
    case Growth = 'growth';

    public function label(): string
    {
        return match ($this) {
            self::Starter => 'Starter',
            self::Growth => 'Growth',
        };
    }
}
