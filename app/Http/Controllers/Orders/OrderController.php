<?php

namespace App\Http\Controllers\Orders;

use App\Enums\PrintOrderStatus;
use App\Enums\RoleSlug;
use App\Http\Controllers\Branches\BranchSwitchController;
use App\Http\Controllers\Controller;
use App\Http\Requests\Orders\ConfirmOrderDeadlineRequest;
use App\Http\Requests\Orders\ConfirmOrderPriceRequest;
use App\Http\Requests\Orders\UpdateOrderDetailsRequest;
use App\Http\Requests\Orders\UpdateOrderStatusRequest;
use App\Models\Branch;
use App\Models\PrintOrder;
use App\Models\User;
use App\Services\Entitlements\EntitlementService;
use App\Services\Messaging\WhatsAppLinkBuilder;
use App\Services\Orders\DepositGateService;
use App\Services\Orders\OrderWorkflowService;
use App\Support\Phone;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class OrderController extends Controller
{
    public function __construct(
        private readonly OrderWorkflowService $workflow,
        private readonly DepositGateService $deposits,
        private readonly EntitlementService $entitlements,
    ) {}

    public function index(Request $request): View
    {
        $this->authorize('viewAny', PrintOrder::class);
        $request->validate([
            'workflow' => ['nullable', 'in:all,new,active,design,production,ready'],
        ]);

        $user = $request->user();
        $query = PrintOrder::query()->with(['customer', 'branch', 'assignedTo'])->latest();

        if ($user?->hasRole(RoleSlug::BranchManager) && $user->branch_id) {
            $query->where('branch_id', $user->branch_id);
        } elseif ($user?->hasRole(RoleSlug::Designer) || $user?->hasRole(RoleSlug::Production)) {
            $query->where('assigned_to_user_id', $user->id);
        } elseif ($user?->hasRole(RoleSlug::Cashier) && $user->branch_id) {
            $query->where('branch_id', $user->branch_id);
        } elseif ($sessionBranch = session(BranchSwitchController::SESSION_KEY)) {
            $query->where('branch_id', (int) $sessionBranch);
        }

        $workflow = $request->string('workflow')->toString() ?: 'all';
        match ($workflow) {
            'new' => $query->whereIn('status', [
                PrintOrderStatus::NewRequest->value,
                PrintOrderStatus::UnderReview->value,
            ]),
            'active' => $query->where(function ($orders): void {
                $orders->whereIn('status', [
                    PrintOrderStatus::Confirmed->value,
                    PrintOrderStatus::OnHold->value,
                ])->orWhere(function ($needsInformation): void {
                    $needsInformation->where('status', PrintOrderStatus::NeedsInformation->value)
                        ->where(function ($jobTypes): void {
                            $jobTypes->whereNull('job_type')->orWhere('job_type', '!=', 'design');
                        });
                });
            }),
            'design' => $query->where(function ($orders): void {
                $orders->where('status', PrintOrderStatus::AwaitingApproval->value)
                    ->orWhere(function ($needsInformation): void {
                        $needsInformation->where('status', PrintOrderStatus::NeedsInformation->value)
                            ->where('job_type', 'design');
                    });
            }),
            'production' => $query->where('status', PrintOrderStatus::Production->value),
            'ready' => $query->where('status', PrintOrderStatus::ReadyForCollection->value),
            default => null,
        };

        if ($status = $request->string('status')->toString()) {
            $query->where('status', $status);
        }

        if ($filter = $request->string('filter')->toString()) {
            $todayStart = now('Africa/Accra')->startOfDay();
            $todayEnd = now('Africa/Accra')->endOfDay();
            $upcomingEnd = now('Africa/Accra')->addDays(7)->endOfDay();

            match ($filter) {
                'due_today' => $query->where(function ($q) use ($todayStart, $todayEnd): void {
                    $q->whereBetween('confirmed_deadline_at', [$todayStart, $todayEnd])
                        ->orWhere(function ($inner) use ($todayStart, $todayEnd): void {
                            $inner->whereNull('confirmed_deadline_at')
                                ->whereBetween('requested_deadline_at', [$todayStart, $todayEnd]);
                        });
                }),
                'overdue' => $query->whereNotIn('status', [
                    PrintOrderStatus::Completed->value,
                    PrintOrderStatus::Cancelled->value,
                ])->where(function ($q) use ($todayStart): void {
                    $q->where('confirmed_deadline_at', '<', $todayStart)
                        ->orWhere(function ($inner) use ($todayStart): void {
                            $inner->whereNull('confirmed_deadline_at')
                                ->where('requested_deadline_at', '<', $todayStart);
                        });
                }),
                'upcoming' => $query->whereNotIn('status', [
                    PrintOrderStatus::Completed->value,
                    PrintOrderStatus::Cancelled->value,
                ])->where(function ($q) use ($todayEnd, $upcomingEnd): void {
                    $q->whereBetween('confirmed_deadline_at', [$todayEnd, $upcomingEnd])
                        ->orWhere(function ($inner) use ($todayEnd, $upcomingEnd): void {
                            $inner->whereNull('confirmed_deadline_at')
                                ->whereBetween('requested_deadline_at', [$todayEnd, $upcomingEnd]);
                        });
                }),
                'awaiting_customer' => $query->whereIn('status', [
                    PrintOrderStatus::NeedsInformation->value,
                    PrintOrderStatus::AwaitingApproval->value,
                ]),
                'ready' => $query->where('status', PrintOrderStatus::ReadyForCollection->value),
                'outstanding' => $query->whereIn('payment_status', ['unpaid', 'partial'])
                    ->whereNotNull('quoted_amount')
                    ->where('quoted_amount', '>', 0),
                default => null,
            };
        }

        if ($search = $request->string('q')->toString()) {
            $query->where(function ($q) use ($search): void {
                $q->where('reference', 'ilike', "%{$search}%")
                    ->orWhereHas('customer', function ($customer) use ($search): void {
                        $customer->where('name', 'ilike', "%{$search}%")
                            ->orWhere('phone', 'ilike', "%{$search}%")
                            ->orWhere('phone_normalized', 'ilike', "%{$search}%");
                    });

                if (ctype_digit($search)) {
                    $q->orWhereKey((int) $search)
                        ->orWhereHas('customer', fn ($customer) => $customer->whereKey((int) $search));
                }
            });
        }

        return view('orders.index', [
            'orders' => $query->paginate(25)->withQueryString(),
            'statuses' => PrintOrderStatus::cases(),
            'workflow' => $workflow,
            'workflows' => [
                'all' => 'All orders',
                'new' => 'New orders',
                'active' => 'Active orders',
                'design' => 'Design & proof',
                'production' => 'In production',
                'ready' => 'Ready for collection',
            ],
        ]);
    }

    public function show(Request $request, PrintOrder $order): View
    {
        $this->authorize('view', $order);

        $order->load([
            'customer',
            'branch',
            'assignedTo',
            'files',
            'statusHistories' => fn ($query) => $query->with('changedBy')->oldest(),
            'proofs',
        ]);

        $wa = null;
        $shopPhone = $request->user()?->company?->phone
            ?: ($request->user()?->company?->settings['momo_number'] ?? null);
        if ($shopPhone) {
            $wa = app(WhatsAppLinkBuilder::class)->forOrder($order, $shopPhone);
        }

        $shop = $request->user()?->company;
        $status = $order->status instanceof PrintOrderStatus
            ? $order->status
            : PrintOrderStatus::from((string) $order->status);
        $allowedTransitions = collect($this->workflow->allowedTransitions($status))
            ->filter(fn (PrintOrderStatus $nextStatus): bool => $request->user()->can('transitionStatus', [$order, $nextStatus]))
            ->values()
            ->all();

        $customerFiles = $order->files->where('source', 'customer')->values();
        $shopFiles = $order->files->filter(fn ($file) => ($file->source ?? 'shop') !== 'customer')->values();
        $needsProofs = $order->job_type === 'design' || $order->proofs->isNotEmpty();
        $hasGrowth = $shop ? $this->entitlements->hasGrowth($shop) : false;
        $assignableStaff = collect();
        if ($hasGrowth && $request->user()?->can('assign', $order)) {
            $staffQuery = User::query()
                ->where('company_id', $shop->id)
                ->whereHas('role', fn ($q) => $q->whereIn('slug', [
                    RoleSlug::ShopAssistant->value,
                    RoleSlug::BranchManager->value,
                    RoleSlug::Designer->value,
                    RoleSlug::Production->value,
                    RoleSlug::Cashier->value,
                ]));
            if ($request->user()->hasRole(RoleSlug::BranchManager)) {
                $staffQuery->where('branch_id', $request->user()->branch_id);
            }
            $assignableStaff = $staffQuery->orderBy('name')->get(['id', 'name', 'branch_id', 'role_id']);
        }

        $liveBranches = $shop
            ? Branch::query()
                ->where('tenant_id', $shop->id)
                ->where(function ($q): void {
                    $q->where('status', 'live')->orWhereNull('status');
                })
                ->when($request->user()?->hasRole(RoleSlug::BranchManager), fn ($q) => $q->whereKey($request->user()->branch_id))
                ->orderBy('name')
                ->get()
            : collect();

        return view('orders.show', [
            'order' => $order,
            'whatsappUrl' => $wa,
            'depositRequired' => $shop ? $this->deposits->depositRequiredAmount($order, $shop) : 0.0,
            'depositPercent' => $shop ? $this->deposits->depositPercent($order, $shop) : 0.0,
            'allowedTransitions' => $allowedTransitions,
            'nextStep' => $this->workflow->nextStepPanel($order),
            'customerFiles' => $customerFiles,
            'shopFiles' => $shopFiles,
            'needsProofs' => $needsProofs,
            'shopSlug' => $shop?->slug,
            'hasGrowth' => $hasGrowth,
            'assignableStaff' => $assignableStaff,
            'liveBranches' => $liveBranches,
            'canDownloadProofs' => ! $request->user()?->hasRole(RoleSlug::Cashier),
            'showFiles' => ! $request->user()?->hasRole(RoleSlug::Production)
                && ! $request->user()?->hasRole(RoleSlug::Cashier),
        ]);
    }

    public function updateDetails(UpdateOrderDetailsRequest $request, PrintOrder $order): RedirectResponse
    {
        $this->authorize('update', $order);

        $data = $request->validated();

        $order->forceFill([
            'job_type' => $data['job_type'],
            'quantity' => (int) $data['quantity'],
            'specifications' => $data['specifications'] ?? null,
            'instructions' => $data['instructions'] ?? null,
            'fulfillment_preference' => $data['fulfillment_preference'] ?? $order->fulfillment_preference,
        ])->save();

        $customer = $order->customer()
            ->withoutGlobalScopes()
            ->where('tenant_id', $order->tenant_id)
            ->first();

        if ($customer !== null) {
            $updates = [];
            if (array_key_exists('customer_email', $data)) {
                $updates['email'] = $data['customer_email'];
            }
            if (! empty($data['customer_name'])) {
                $updates['name'] = $data['customer_name'];
            }
            if (! empty($data['customer_phone'])) {
                $updates['phone'] = $data['customer_phone'];
                $updates['phone_normalized'] = Phone::normalizeGhana($data['customer_phone']);
            }
            if ($updates !== []) {
                $customer->fill($updates)->save();
            }
        }

        return redirect()
            ->to(route('orders.show', $order).'#details')
            ->with('success', 'Order details saved.');
    }

    public function updateStatus(UpdateOrderStatusRequest $request, PrintOrder $order): RedirectResponse
    {
        $this->workflow->transition(
            $order,
            PrintOrderStatus::from($request->string('status')->toString()),
            $request->user(),
            $request->input('note'),
        );

        return redirect()
            ->to(route('orders.show', $order).'#details')
            ->with('success', 'Order status updated.');
    }

    public function confirmDeadline(ConfirmOrderDeadlineRequest $request, PrintOrder $order): RedirectResponse
    {
        $this->authorize('confirmDeadline', $order);

        $this->workflow->confirmDeadline(
            $order,
            $request->date('confirmed_deadline_at'),
            $request->user(),
        );

        return redirect()
            ->to(route('orders.show', $order).'#details')
            ->with('success', 'Pickup time confirmed.');
    }

    public function confirmPrice(ConfirmOrderPriceRequest $request, PrintOrder $order): RedirectResponse
    {
        $this->authorize('confirmPrice', $order);

        $this->workflow->confirmPrice(
            $order,
            (float) $request->input('quoted_amount'),
            $request->user(),
        );

        return redirect()
            ->to(route('orders.show', $order).'#details')
            ->with('success', 'Price confirmed.');
    }
}
