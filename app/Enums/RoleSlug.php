<?php

namespace App\Enums;

enum RoleSlug: string
{
    case SystemAdministrator = 'system_administrator';
    case SalesManager = 'sales_manager';
    case SalesRepresentative = 'sales_representative';
    case ServiceRepresentative = 'service_representative';
    case ReadOnlyUser = 'read_only_user';
    case ShopOwner = 'shop_owner';
    case ShopAssistant = 'shop_assistant';
    case BranchManager = 'branch_manager';
    case Designer = 'designer';
    case Production = 'production';
    case Cashier = 'cashier';

    public function label(): string
    {
        return match ($this) {
            self::SystemAdministrator => 'Platform Administrator',
            self::SalesManager => 'Sales Manager',
            self::SalesRepresentative => 'Sales Representative',
            self::ServiceRepresentative => 'Service Representative',
            self::ReadOnlyUser => 'Read-Only User',
            self::ShopOwner => 'Shop Owner',
            self::ShopAssistant => 'Shop Assistant',
            self::BranchManager => 'Branch Manager',
            self::Designer => 'Designer',
            self::Production => 'Production',
            self::Cashier => 'Cashier',
        };
    }

    /**
     * All Relata shop roles shown in Growth feature copy and Team UI.
     *
     * @return list<self>
     */
    public static function relataDisplayRoles(): array
    {
        return [
            self::ShopOwner,
            self::BranchManager,
            self::ShopAssistant,
            self::Designer,
            self::Production,
            self::Cashier,
            self::SystemAdministrator,
        ];
    }

    /**
     * Roles assignable on Starter Relata shops.
     *
     * @return list<self>
     */
    public static function relataAssignable(): array
    {
        return [self::ShopAssistant];
    }

    /**
     * Extra roles assignable only on active Growth (RL-ROL-001).
     *
     * @return list<self>
     */
    public static function growthAssignable(): array
    {
        return [
            self::ShopAssistant,
            self::BranchManager,
            self::Designer,
            self::Production,
            self::Cashier,
        ];
    }

    /**
     * Roles a Shop Manager may invite (never owner or platform admin).
     *
     * @return list<self>
     */
    public static function managerInviteable(): array
    {
        return [
            self::ShopAssistant,
            self::Designer,
            self::Production,
            self::Cashier,
        ];
    }

    public function canManageTeam(): bool
    {
        // Full Users admin (list/create/edit) — Shop Owner only.
        return $this === self::ShopOwner;
    }

    public function canInviteStaff(): bool
    {
        // Shop Owners invite across the business; Growth Branch Managers invite into their branch only.
        return match ($this) {
            self::ShopOwner, self::BranchManager => true,
            default => false,
        };
    }

    public function canViewInsights(): bool
    {
        return match ($this) {
            self::ShopOwner, self::BranchManager => true,
            default => false,
        };
    }

    public function canManageBilling(): bool
    {
        return $this === self::ShopOwner;
    }

    public function canManagePayments(): bool
    {
        return match ($this) {
            self::ShopOwner, self::ShopAssistant, self::BranchManager, self::Cashier => true,
            default => false,
        };
    }

    public function isGrowthStaffRole(): bool
    {
        return match ($this) {
            self::BranchManager,
            self::Designer,
            self::Production,
            self::Cashier => true,
            default => false,
        };
    }

    public function isLegacyCrmRole(): bool
    {
        return match ($this) {
            self::SalesManager,
            self::SalesRepresentative,
            self::ServiceRepresentative,
            self::ReadOnlyUser => true,
            default => false,
        };
    }
}
