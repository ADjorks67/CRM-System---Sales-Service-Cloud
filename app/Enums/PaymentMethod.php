<?php

namespace App\Enums;

enum PaymentMethod: string
{
    case Cash = 'cash';
    case MobileMoney = 'mobile_money';
    case BankTransfer = 'bank_transfer';
    case Other = 'other';

    /**
     * Methods a shop may offer on its plan. Starter is limited to cash and
     * Mobile Money; Growth keeps every method. Existing records keep their
     * stored method regardless of plan.
     *
     * @return list<self>
     */
    public static function allowedForPlan(bool $hasGrowth): array
    {
        return $hasGrowth ? self::cases() : [self::Cash, self::MobileMoney];
    }

    public function label(): string
    {
        return match ($this) {
            self::Cash => 'Cash',
            self::MobileMoney => 'Mobile Money',
            self::BankTransfer => 'Bank transfer',
            self::Other => 'Other',
        };
    }
}
