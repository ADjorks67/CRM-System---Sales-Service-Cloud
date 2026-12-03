<?php

namespace App\Http\Controllers\Orders;

use App\Enums\PrintOrderStatus;
use App\Enums\RoleSlug;
use App\Http\Controllers\Controller;
use App\Http\Requests\Orders\AcceptOrderRequest;
use App\Http\Requests\Orders\ConfirmOrderDeadlineRequest;
use App\Http\Requests\Orders\ConfirmOrderPriceRequest;
use App\Http\Requests\Orders\UpdateOrderDetailsRequest;
use App\Http\Requests\Orders\UpdateOrderStatusRequest;
use App\Models\Branch;
use App\Models\JobType;
use App\Models\OrderStatusHistory;
use App\Models\PrintOrder;
use App\Models\User;
use App\Services\Entitlements\EntitlementService;
use App\Services\JobTypes\JobTypeCatalog;
use App\Services\Messaging\WhatsAppLinkBuilder;
use App\Services\Orders\DepositGateService;
use App\Services\Orders\OrderArtworkService;
use App\Services\Orders\OrderCustomerViewService;
use App\Services\Orders\OrderWorkflowService;
use App\Services\Receipts\OrderReceiptService;
use App\Support\RelataLabels;
use App\Support\Tenancy\ActiveBranch;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\View\View;

class OrderController extends Controller
{
    public function __construct(
        private readonly OrderWorkflowService $workflow,
        private readonly DepositGateService $deposits,
        private readonly EntitlementService $entitlements,
        private readonly OrderCustomerViewService $customerViews,
        private readonly ActiveBranch $activeBranch,
    ) {}

    public function index(Request $request): View
    {
        $this->authorize('viewAny', PrintOrder::class);
        $request->validate([
            'workflow' => ['nullable', 'in:all,new,active,design,production,ready'],
        ]);

        $user = $request->user();
        $query = PrintOrder::query()->with(['customer', 'branch', 'assignedTo'])->latest();

        if ($tenantId = (int) ($user?->company_id ?? 0)) {
            $this->activeBranch->applyToOrders($query, null, $tenantId);
        }

        if ($user?->hasRole(RoleSlug::BranchManager) && $user->branch_id) {
            $query->where('branch_id', $user->branch_id);
        } elseif ($user?->hasRole(RoleSlug::Designer) || $user?->hasRole(RoleSlug::Production)) {
            $query->where('assigned_to_user_id', $user->id);
        } elseif ($user?->hasRole(RoleSlug::Cashier) && $user->branch_id) {
            $query->where('branch_id', $user->branch_id);
        } elseif (($branchId = $user ? $this->activeBranch->idFor($user) : null) !== null) {
            $query->where('branch_id', $branchId);
        }

        $workflows = [
            'all' => 'Open',
            'new' => 'New',
            'active' => 'Accepted',
            'design' => 'Design & Proof',
            'production' => 'In Production',
            'ready' => 'Ready for Collection',
        ];
        $workflowCounts = [];
        foreach (array_keys($workflows) as $key) {
            $countQuery = clone $query;
            if ($key === 'all') {
                $countQuery->whereNotIn('status', [PrintOrderStatus::Completed->value, PrintOrderStatus::Cancelled->value]);
            } else {
                $this->applyWorkflowFilter($countQuery, $key);
            }
            $workflowCounts[$key] = $countQuery->count();
        }

        if (! $request->filled('q') && $request->string('filter')->toString() !== 'outstanding') {
            $query->whereNotIn('status', [PrintOrderStatus::Completed->value, PrintOrderStatus::Cancelled->value]);
        }

        $workflow = $request->string('workflow')->toString() ?: 'all';
        $this->applyWorkflowFilter($query, $workflow);

        if ($status = $request->string('status')->toString()) {
            $query->where('status', $status);
        }

        if ($filter = $request->string('filter')->toString()) {
            $todayStart = now('Africa/Accra')->startOfDay();
            $todayEnd = now('Africa/Accra')->endOfDay();
            $upcomingStart = now('Africa/Accra')->addDay()->startOfDay();
            $upcomingEnd = now('Africa/Accra')->addDays(7)->endOfDay();

            match ($filter) {
                'new' => $query->whereIn('status', [
                    PrintOrderStatus::NewRequest->value,
                    PrintOrderStatus::UnderReview->value,
                ]),
                'in_production' => $query->where('status', PrintOrderStatus::Production->value),
                'due_today' => $query->whereNotIn('status', [
                    PrintOrderStatus::Completed->value,
                    PrintOrderStatus::Cancelled->value,
                ])->where(function ($q) use ($todayStart, $todayEnd): void {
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
                ])->where(function ($q) use ($upcomingStart, $upcomingEnd): void {
                    $q->whereBetween('confirmed_deadline_at', [$upcomingStart, $upcomingEnd])
                        ->orWhere(function ($inner) use ($upcomingStart, $upcomingEnd): void {
                            $inner->whereNull('confirmed_deadline_at')
                                ->whereBetween('requested_deadline_at', [$upcomingStart, $upcomingEnd]);
                        });
                }),
                'awaiting_customer' => $query->where('status', PrintOrderStatus::NeedsInformation->value),
                'ready' => $query->where('status', PrintOrderStatus::ReadyForCollection->value),
                'outstanding' => $query->where('status', '!=', PrintOrderStatus::Cancelled->value)
                    ->whereNotNull('quoted_amount')
                    ->whereColumn('quoted_amount', '>', 'amount_paid'),
                default => null,
            };
        }

        if ($search = $request->string('q')->toString()) {
            $query->where(function ($q) use ($search): void {
                $q->where('reference', 'ilike', "%{$search}%")
                    ->orWhereHas('customer', function ($customer) use ($search): void {
                        $customer->where('name', 'ilike', "%{$search}%");

                        if (ctype_digit($search)) {
                            $customer->orWhere('phone', $search)->orWhere('phone_normalized', $search);
                        } else {
                            $customer->orWhere('phone', 'ilike', "%{$search}%")
                                ->orWhere('phone_normalized', 'ilike', "%{$search}%");
                        }
                    });

                // Structured specification values are searchable too.
                $q->orWhereRaw('specifications::text ILIKE ?', ["%{$search}%"]);

                if (ctype_digit($search)) {
                    $q->orWhereHas('customer', fn ($customer) => $customer->whereKey((int) $search));
                }
            });
        }

        $orders = $query->paginate(25)->withQueryString();

        // Job type name + short summary built from each type's key fields.
        $catalog = app(JobTypeCatalog::class);
        $tenantId = (int) ($request->user()?->company_id ?? 0);
        $typesByKey = $tenantId ? $catalog->typesForTenant($tenantId)->keyBy('key') : collect();
        $orders->getCollection()->transform(function (PrintOrder $order) use ($catalog, $typesByKey): PrintOrder {
            $type = $typesByKey->get((string) $order->job_type);
            $order->setAttribute('job_type_name', $type?->name
                ?? RelataLabels::label('job_type', (string) $order->job_type));
            $order->setAttribute('spec_summary', $catalog->summarize($order, $type));

            return $order;
        });

        return view('orders.index', [
            'orders' => $orders,
            'statuses' => PrintOrderStatus::cases(),
            'workflow' => $workflow,
            'workflows' => $workflows,
            'workflowCounts' => $workflowCounts,
        ]);
    }

    private function applyWorkflowFilter(Builder $query, string $workflow): void
    {
        match ($workflow) {
            'new' => $query->whereIn('status', [PrintOrderStatus::NewRequest->value, PrintOrderStatus::UnderReview->value]),
            'active' => $query->where('status', PrintOrderStatus::Confirmed->value),
            'design' => $query->where('status', PrintOrderStatus::AwaitingApproval->value),
            'production' => $query->where('status', PrintOrderStatus::Production->value),
            'ready' => $query->where('status', PrintOrderStatus::ReadyForCollection->value),
            default => null,
        };
    }

    public function show(Request $request, PrintOrder $order): View
    {
        $this->authorize('view', $order);

        $order->load([
            'customer',
            'branch',
            'assignedTo',
            'customerViewReviewedBy',
            'files',
            'payments.recordedBy',
            'payments.reversal.recordedBy',
            'payments.histories.changedBy',
            'statusHistories' => fn ($query) => $query->with('changedBy')->oldest(),
            'proofs.files',
        ]);

        $wa = null;
        $shopPhone = $request->user()?->company?->phone
            ?: ($request->user()?->company?->settings['momo_number'] ?? null);
        if ($shopPhone) {
            $wa = app(WhatsAppLinkBuilder::class)->forOrder($order, $shopPhone);
        }
        $receiptWa = null;
        $latestReceiptEarly = app(OrderReceiptService::class)->latestFor($order);
        if ($shopPhone && $latestReceiptEarly !== null && ! $latestReceiptEarly->isVoided()) {
            $receiptWa = app(WhatsAppLinkBuilder::class)->receiptReadyForOrder($order, $shopPhone);
        }
        $proofWa = null;
        if ($shopPhone && $order->latestProof() !== null) {
            $proofWa = app(WhatsAppLinkBuilder::class)->proofReadyForOrder($order, $shopPhone);
        }

        $shop = $request->user()?->company;
        $status = $order->status instanceof PrintOrderStatus
            ? $order->status
            : PrintOrderStatus::from((string) $order->status);
        $completedAt = $order->statusHistories->first(
            fn ($history) => $history->to_status === PrintOrderStatus::Completed
        )?->created_at;
        $allowedTransitions = collect($this->workflow->allowedTransitions($status))
            ->filter(fn (PrintOrderStatus $nextStatus): bool => $request->user()->can('transitionStatus', [$order, $nextStatus]))
            ->values()
            ->all();

        $customerFiles = $order->files->where('source', 'customer')->values();
        $shopFiles = $order->files
            ->filter(fn ($file) => ($file->source ?? 'shop') !== 'customer' && $file->order_proof_id === null)
            ->values();
        $needsProofs = $order->requiresDesignProof() || $order->proofs->isNotEmpty();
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

        $catalog = app(JobTypeCatalog::class);
        $tenantId = (int) ($shop?->id ?? $order->tenant_id);
        $jobTypes = $tenantId ? $catalog->typesForTenant($tenantId) : collect();
        $jobTypeFields = $jobTypes->mapWithKeys(
            fn (JobType $type) => [$type->key => $catalog->fields($type)]
        )->all();

        // Editing agreed details after a confirmed price or approved review
        // needs a customer heads-up; the change itself stays possible.
        $priceLocked = $order->quoted_amount !== null
            || in_array($status, [
                PrintOrderStatus::Confirmed,
                PrintOrderStatus::AwaitingApproval,
                PrintOrderStatus::Production,
                PrintOrderStatus::ReadyForCollection,
            ], true);

        $orderIsClosed = in_array($status, [PrintOrderStatus::Completed, PrintOrderStatus::Cancelled], true);
        $isPreAccept = in_array($status, [
            PrintOrderStatus::NewRequest,
            PrintOrderStatus::UnderReview,
            PrintOrderStatus::NeedsInformation,
        ], true);
        $nextStep = $this->workflow->nextStepPanel($order);
        $menuTransitions = collect($allowedTransitions)
            ->reject(fn (PrintOrderStatus $transition) => $transition->value === ($nextStep['primary_status'] ?? null))
            ->reject(fn (PrintOrderStatus $transition) => $isPreAccept && $transition === PrintOrderStatus::Confirmed)
            ->values();
        $specNotifyUrl = null;
        if ($priceLocked && ! $orderIsClosed && $order->customer?->phone) {
            $digits = preg_replace('/\D+/', '', (string) $order->customer->phone_normalized)
                ?: (preg_replace('/\D+/', '', (string) $order->customer->phone) ?? '');
            if (str_starts_with($digits, '0')) {
                $digits = '233'.substr($digits, 1);
            }
            if ($digits !== '') {
                $message = rawurlencode(
                    "Hello {$order->customer->name}, the details for your order {$order->reference} were updated. ".
                    'Please check your tracking page: '.route('public.orders.track', [
                        'shop' => $shop?->slug ?? 'shop',
                        'token' => $order->tracking_token,
                    ])
                );
                $specNotifyUrl = 'https://wa.me/'.$digits.'?text='.$message;
            }
        }

        $originalRequest = $order->originalRequest();
        $originalType = $catalog->findForTenant(
            $tenantId,
            (string) ($originalRequest['job_type'] ?? $order->job_type),
        );
        $customerViewIsCurrent = $request->user()->can('reviewCustomerView', $order)
            ? $this->customerViews->isCurrent($order)
            : false;

        return view('orders.show', [
            'order' => $order,
            'completedAt' => $completedAt,
            'whatsappUrl' => $wa,
            'receiptWhatsAppUrl' => $receiptWa,
            'proofWhatsAppUrl' => $proofWa,
            'depositRequired' => $shop ? $this->deposits->depositRequiredAmount($order, $shop) : 0.0,
            'depositPercent' => $shop ? $this->deposits->depositPercent($order, $shop) : 0.0,
            'allowedTransitions' => $allowedTransitions,
            'nextStep' => $nextStep,
            'menuTransitions' => $menuTransitions,
            'latestProof' => $order->latestProof(),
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
            'hasRecordedPayments' => $order->hasPaymentLock(),
            'latestReceipt' => $latestReceiptEarly,
            'canEditPrice' => $request->user()->can('confirmPrice', $order),
            'jobTypes' => $jobTypes,
            'jobTypeFields' => $jobTypeFields,
            'specRows' => $order->specDisplayRows(),
            'originalRows' => $order->originalRequestSpecRows(),
            'originalRequest' => $originalRequest,
            'originalJobTypeName' => $originalType?->name
                ?? RelataLabels::label('job_type', (string) ($originalRequest['job_type'] ?? $order->job_type)),
            'originalJobType' => $originalType,
            'priceLocked' => $priceLocked,
            'specNotifyUrl' => $specNotifyUrl,
            'needsDesignReview' => $order->jobTypeDefinition()?->needs_design_review ?? false,
            'customerViewIsCurrent' => $customerViewIsCurrent,
        ]);
    }

    public function accept(AcceptOrderRequest $request, PrintOrder $order): RedirectResponse
    {
        $this->workflow->accept(
            $order,
            (float) $request->input('quoted_amount'),
            $request->date('confirmed_deadline_at'),
            $request->input('customer_note'),
            $request->input('change_reason'),
            $request->user(),
        );

        return redirect()
            ->to(route('orders.show', $order).'#details')
            ->with('success', 'Order accepted with confirmed price and pickup.');
    }

    public function updateDetails(UpdateOrderDetailsRequest $request, PrintOrder $order): RedirectResponse
    {
        $this->authorize('update', $order);

        $data = $request->validated();
        $type = $request->resolvedJobType();
        $catalog = app(JobTypeCatalog::class);

        abort_if($type === null, 422);

        $specifications = $request->cleanedSpecifications();

        // Attach uploads for file-type fields and record their file names.
        $fileFieldKeys = collect($catalog->fields($type))
            ->where('type', 'file')
            ->pluck('key')
            ->all();
        $uploads = collect($request->file('spec_files', []) ?? [])->only($fileFieldKeys);

        if ($uploads->isNotEmpty()) {
            $shop = $order->tenant ?? $request->user()->company;
            foreach ($uploads as $fieldKey => $upload) {
                if (! $upload instanceof UploadedFile) {
                    continue;
                }

                $stored = app(OrderArtworkService::class)->attachOne($shop, $order, $upload, 'shop');
                $specifications = array_merge($specifications ?? [], [(string) $fieldKey => $stored->original_name]);
            }
        }

        $quantity = $type->uses_quantity ? (int) ($data['quantity'] ?? $order->quantity) : 1;
        $fulfillment = $type->uses_pickup
            ? ($data['fulfillment_preference'] ?? $order->fulfillment_preference)
            : null;
        $instructions = $data['instructions'] ?? null;

        $changes = $this->detailChanges(
            $order,
            $catalog,
            $type,
            $specifications,
            $quantity,
            $fulfillment,
            $instructions,
            (string) $data['job_type'],
        );

        DB::transaction(function () use ($order, $type, $specifications, $quantity, $fulfillment, $instructions, $changes, $request): void {
            $order->forceFill([
                'job_type' => $type->key,
                'quantity' => $quantity,
                'specifications' => $specifications,
                'instructions' => $instructions,
                'fulfillment_preference' => $fulfillment,
            ])->save();

            // The customer's original request snapshot is never touched here.
            if ($changes !== []) {
                OrderStatusHistory::query()->create([
                    'tenant_id' => $order->tenant_id,
                    'print_order_id' => $order->id,
                    'from_status' => $order->status,
                    'to_status' => $order->status,
                    'changed_by_user_id' => $request->user()->id,
                    'note' => "Agreed details updated:\n".implode("\n", $changes),
                ]);
            }
        });

        return redirect()
            ->to(route('orders.show', $order).'#specifications')
            ->with('success', 'Agreed details saved.');
    }

    /**
     * Human-readable "Field: old → new" lines for everything that changed.
     *
     * @param  array<string, mixed>|null  $specifications
     * @return list<string>
     */
    private function detailChanges(
        PrintOrder $order,
        JobTypeCatalog $catalog,
        JobType $newType,
        ?array $specifications,
        int $quantity,
        ?string $fulfillment,
        ?string $instructions,
        string $newJobTypeKey,
    ): array {
        $changes = [];

        $oldType = $order->jobTypeDefinition();
        $oldSpecs = $order->specifications ?? [];
        $newSpecs = $specifications ?? [];

        $fieldLabels = [];
        $fieldDefs = [];
        foreach ([$oldType, $newType] as $type) {
            if ($type === null) {
                continue;
            }
            foreach ($catalog->fields($type) as $field) {
                $fieldLabels[$field['key']] = $field['label'];
                $fieldDefs[$field['key']] ??= $field;
            }
        }

        if ((string) $order->job_type !== $newJobTypeKey) {
            $oldName = $oldType?->name ?? RelataLabels::label('job_type', (string) $order->job_type);
            $changes[] = '• Job type: '.$oldName.' → '.$newType->name;
        }

        if ((int) $order->quantity !== $quantity) {
            $changes[] = '• Quantity: '.(int) $order->quantity.' → '.$quantity;
        }

        $oldFulfillment = $order->fulfillment_preference;
        if ($oldFulfillment !== $fulfillment) {
            $changes[] = '• Fulfillment: '.($oldFulfillment ?: '—').' → '.($fulfillment ?: '—');
        }

        if ((string) ($order->instructions ?? '') !== (string) ($instructions ?? '')) {
            $changes[] = '• Instructions updated';
        }

        $specKeys = array_values(array_unique(array_merge(array_keys($oldSpecs), array_keys($newSpecs))));
        sort($specKeys);

        foreach ($specKeys as $key) {
            $oldValue = $oldSpecs[$key] ?? null;
            $newValue = $newSpecs[$key] ?? null;

            if ($oldValue === $newValue) {
                continue;
            }

            // Skip companion "other" keys; they are reported with their parent.
            if (str_ends_with((string) $key, '_other')) {
                continue;
            }

            $label = $fieldLabels[$key] ?? Str::headline(str_replace('_', ' ', (string) $key));
            $field = $fieldDefs[$key] ?? null;

            $oldDisplay = $this->specValueDisplay($catalog, $field, $oldValue);
            $newDisplay = $this->specValueDisplay($catalog, $field, $newValue);

            if ($oldDisplay === $newDisplay) {
                continue;
            }

            $changes[] = '• '.$label.': '.$oldDisplay.' → '.$newDisplay;
        }

        return $changes;
    }

    private function specValueDisplay(JobTypeCatalog $catalog, ?array $field, mixed $value): string
    {
        if ($value === null || $value === '') {
            return '—';
        }

        if ($field !== null) {
            return $catalog->displayValue($field, $value);
        }

        if (is_array($value)) {
            return implode(', ', array_map('strval', $value));
        }

        return is_scalar($value) ? (string) $value : '—';
    }

    public function updateStatus(UpdateOrderStatusRequest $request, PrintOrder $order): RedirectResponse
    {
        $this->workflow->transition(
            $order,
            PrintOrderStatus::from($request->string('status')->toString()),
            $request->user(),
            $request->input('note'),
            $request->boolean('collection_confirmed'),
            $request->input('override_reason'),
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
            $request->input('change_reason'),
        );

        return redirect()
            ->to(route('orders.show', $order).'#details')
            ->with('success', 'Price confirmed.');
    }

    public function reopen(Request $request, PrintOrder $order): RedirectResponse
    {
        $this->authorize('reopen', $order);
        $request->validate(['note' => ['nullable', 'string', 'max:2000']]);

        $this->workflow->reopen($order, $request->user(), $request->input('note'));

        return redirect()->to(route('orders.show', $order).'#details')->with('success', 'Order reopened.');
    }
}
