<?php

namespace App\Services\Notifications;

use App\Enums\PaymentRecordingStatus;
use App\Enums\PrintOrderStatus;
use App\Enums\RoleSlug;
use App\Models\OrderPayment;
use App\Models\PrintOrder;
use App\Models\User;
use App\Notifications\OrderEventNotification;
use App\Support\Tenancy\ActiveBranch;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

class StaffNotificationService
{
    public const NEW_ORDER = 'new_order';

    public const PAYMENT_CLAIM = 'payment_claim';

    public const PAYMENT_CONFIRMED = 'payment_confirmed';

    public const PROOF_APPROVED = 'proof_approved';

    public const PROOF_CHANGES = 'proof_changes';

    private const PAYMENT_KINDS = [self::PAYMENT_CLAIM, self::PAYMENT_CONFIRMED];

    private const BADGE_CACHE_SECONDS = 20;

    public function __construct(private readonly ActiveBranch $activeBranch) {}

    public function orderSubmitted(PrintOrder $order): void
    {
        $customer = $order->customer?->name;

        $this->dispatch(
            $order,
            self::NEW_ORDER,
            'New order '.$order->reference.($customer ? ' from '.$customer : '').' is waiting for review.',
            route('orders.show', $order),
        );
    }

    public function paymentClaimed(PrintOrder $order, OrderPayment $payment): void
    {
        $this->dispatch(
            $order,
            self::PAYMENT_CLAIM,
            'Payment claim of '.$payment->currency.' '.number_format((float) $payment->amount, 2).' for order '.$order->reference.' is waiting for confirmation.',
            route('payments.show', $payment),
        );
    }

    public function paymentConfirmed(PrintOrder $order, OrderPayment $payment): void
    {
        $this->dispatch(
            $order,
            self::PAYMENT_CONFIRMED,
            'Payment of '.$payment->currency.' '.number_format((float) $payment->amount, 2).' for order '.$order->reference.' was confirmed.',
            route('payments.show', $payment),
        );
    }

    public function proofApproved(PrintOrder $order, int $version): void
    {
        $this->dispatch(
            $order,
            self::PROOF_APPROVED,
            'Customer approved proof v'.$version.' for order '.$order->reference.'.',
            route('orders.show', $order),
        );
    }

    public function proofChangesRequested(PrintOrder $order, int $version, ?string $comment): void
    {
        $message = 'Customer requested changes to proof v'.$version.' for order '.$order->reference.'.';
        if (filled($comment)) {
            $message .= ' “'.Str::limit($comment, 120).'”';
        }

        $this->dispatch($order, self::PROOF_CHANGES, $message, route('orders.show', $order));
    }

    /**
     * @return array{orders: int, payments: int}
     */
    public function badgeCounts(User $user): array
    {
        if (! $user->company_id) {
            return ['orders' => 0, 'payments' => 0];
        }

        return Cache::remember(
            'staff-badges:'.$user->id,
            self::BADGE_CACHE_SECONDS,
            fn (): array => [
                'orders' => $this->waitingOrdersCount($user),
                'payments' => $this->pendingClaimsCount($user),
            ],
        );
    }

    public function unreadCount(User $user): int
    {
        return $user->unreadNotifications()->count();
    }

    /**
     * @return Collection<int, DatabaseNotification>
     */
    public function recentEvents(User $user, int $limit = 30): Collection
    {
        return $user->notifications()
            ->where('created_at', '>=', now()->subDays(30))
            ->latest('created_at')
            ->limit($limit)
            ->get();
    }

    public function markAllRead(User $user): void
    {
        $user->unreadNotifications()->update(['read_at' => now()]);
    }

    private function dispatch(PrintOrder $order, string $kind, string $message, string $url): void
    {
        $order->loadMissing('customer');

        foreach ($this->recipients($order, $kind) as $user) {
            $user->notify(new OrderEventNotification(
                kind: $kind,
                message: $message,
                reference: (string) $order->reference,
                url: $url,
            ));
        }
    }

    /**
     * @return Collection<int, User>
     */
    private function recipients(PrintOrder $order, string $kind): Collection
    {
        return User::query()
            ->where('company_id', $order->tenant_id)
            ->where('is_active', true)
            ->with('role')
            ->get()
            ->filter(fn (User $user): bool => $this->branchMatches($user, $order)
                && (! in_array($kind, self::PAYMENT_KINDS, true) || $this->canReceivePaymentEvents($user)))
            ->values();
    }

    private function branchMatches(User $user, PrintOrder $order): bool
    {
        return $user->branch_id === null
            || ($order->branch_id !== null && (int) $user->branch_id === (int) $order->branch_id);
    }

    private function canReceivePaymentEvents(User $user): bool
    {
        if ($user->isShopOwner() || $user->hasRole(RoleSlug::BranchManager)) {
            return true;
        }

        if ($user->hasRole(RoleSlug::ShopAssistant) || $user->hasRole(RoleSlug::Cashier)) {
            return (bool) $user->can_decide_payments;
        }

        return false;
    }

    private function waitingOrdersCount(User $user): int
    {
        $tenantId = (int) $user->company_id;

        $query = PrintOrder::withoutGlobalScopes()
            ->where('tenant_id', $tenantId)
            ->whereIn('status', [
                PrintOrderStatus::NewRequest->value,
                PrintOrderStatus::UnderReview->value,
            ]);

        $this->activeBranch->applyToOrders($query, null, $tenantId);

        if ($user->hasRole(RoleSlug::BranchManager) && $user->branch_id) {
            $query->where('branch_id', $user->branch_id);
        } elseif ($user->hasRole(RoleSlug::Designer) || $user->hasRole(RoleSlug::Production)) {
            $query->where('assigned_to_user_id', $user->id);
        } elseif ($user->hasRole(RoleSlug::Cashier) && $user->branch_id) {
            $query->where('branch_id', $user->branch_id);
        } elseif (($branchId = $this->activeBranch->idFor($user)) !== null) {
            $query->where('branch_id', $branchId);
        }

        return $query->count();
    }

    private function pendingClaimsCount(User $user): int
    {
        $tenantId = (int) $user->company_id;

        return $this->activeBranch
            ->applyToPayments(
                OrderPayment::withoutGlobalScopes()
                    ->where('tenant_id', $tenantId)
                    ->where('recording_status', PaymentRecordingStatus::AwaitingConfirmation->value),
                $this->activeBranch->idFor($user),
                $tenantId,
            )
            ->count();
    }
}
