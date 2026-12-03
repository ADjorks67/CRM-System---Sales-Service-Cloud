<?php

namespace Database\Seeders;

use App\Enums\PaymentMethod;
use App\Enums\PaymentRecordingStatus;
use App\Enums\PrintOrderStatus;
use App\Enums\RoleSlug;
use App\Enums\SubscriptionStatus;
use App\Models\Branch;
use App\Models\Company;
use App\Models\Customer;
use App\Models\Invoice;
use App\Models\OrderPayment;
use App\Models\OrderProof;
use App\Models\PrintOrder;
use App\Models\Quotation;
use App\Models\Role;
use App\Models\StaffBranchAssignment;
use App\Models\Subscription;
use App\Models\User;
use App\Services\Entitlements\PlanCatalog;
use App\Services\JobTypes\JobTypeCatalog;
use App\Services\PasswordHistoryService;
use App\Services\Payments\OrderPaymentCalculator;
use App\Services\Receipts\OrderReceiptService;
use App\Support\OpeningHours;
use App\Support\Phone;
use App\Support\Tenancy\TenantContext;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Local demo tenant on the Growth plan. Idempotent: every row is keyed by a
 * deterministic email, slug, reference or phone, and nothing is ever deleted.
 * Refuses to run in production.
 */
class GrowthDemoSeeder extends Seeder
{
    private const COMPANY_SLUG = 'growth-demo';

    private const PASSWORD = 'Demo@12345';

    public function run(): void
    {
        if (app()->environment('production')) {
            $this->command?->warn('GrowthDemoSeeder refused: APP_ENV is production.');

            return;
        }

        $this->call(RolePermissionSeeder::class);

        $company = $this->seedCompany();
        $plan = app(PlanCatalog::class)->findByCode('growth');

        if ($plan === null) {
            $this->command?->warn('GrowthDemoSeeder: no active Growth plan found.');

            return;
        }

        $this->seedSubscription($company, $plan->id);

        app(TenantContext::class)->runAs((int) $company->id, function () use ($company): void {
            app(JobTypeCatalog::class)->ensureDefaults((int) $company->id);

            $branches = $this->seedBranches($company);
            $users = $this->seedUsers($company, $branches);
            $customers = $this->seedCustomers($company);
            $orders = $this->seedOrders($company, $branches, $customers, $users);
            $this->seedCommercialDocuments($company, $customers, $orders);
            $this->seedStaffAssignments($company, $branches, $users);
        });

        $this->printLogins();
    }

    private function seedCompany(): Company
    {
        $schedule = [];
        foreach (OpeningHours::days() as $day) {
            $weekday = in_array($day, ['monday', 'tuesday', 'wednesday', 'thursday', 'friday'], true);
            $saturday = $day === 'saturday';
            $schedule[$day] = $weekday
                ? ['open' => true, 'opens_at' => '08:00', 'closes_at' => '17:00']
                : ($saturday
                    ? ['open' => true, 'opens_at' => '09:00', 'closes_at' => '14:00']
                    : ['open' => false, 'opens_at' => null, 'closes_at' => null]);
        }

        $hours = OpeningHours::fromRequest([
            'opening_hours_schedule' => $schedule,
            'opening_hours_notes' => 'Closed on public holidays.',
        ]);
        $openingHoursNotes = 'Closed on public holidays.';

        return Company::query()->updateOrCreate(
            ['slug' => self::COMPANY_SLUG],
            [
                'name' => 'Growth Demo Prints',
                'phone' => '0244000000',
                'setup_completed' => true,
                'orders_paused' => false,
                'settings' => [
                    'momo_network' => 'MTN',
                    'momo_number' => '0244000000',
                    'momo_account_name' => 'Growth Demo Prints',
                    'bank_details' => 'GCB Bank — 1234567890 — Growth Demo Prints',
                    'paystack_payment_link' => null,
                    'paystack_payment_label' => 'Pay online',
                    'payment_methods' => [
                        'cash' => true,
                        'mobile_money' => true,
                        'bank_transfer' => true,
                        'paystack_link' => false,
                    ],
                    'deposit_percent' => 30,
                    'deposit_rules' => [],
                    'email_notifications_enabled' => true,
                    'opening_hours_schedule' => $hours['schedule'],
                    'opening_hours_notes' => $openingHoursNotes,
                    'opening_hours' => $hours['summary'],
                    'whatsapp_template' => null,
                    'receipt_brand_color' => '#1E40AF',
                    'require_proof_approval_before_production' => true,
                    'slot_length_minutes' => 30,
                    'slot_lead_time_hours' => 2,
                    'slot_max_orders' => 3,
                    'open_sundays' => false,
                    'open_hour' => 8,
                    'close_hour' => 17,
                ],
            ],
        );
    }

    private function seedSubscription(Company $company, int $planId): void
    {
        $periodDays = (int) config('relata.billing.period_days', 30);

        Subscription::query()->updateOrCreate(
            ['tenant_id' => $company->id],
            [
                'plan_id' => $planId,
                'status' => SubscriptionStatus::Active->value,
                'starts_at' => now()->subDays(12),
                'ends_at' => now()->addDays($periodDays - 12),
                'renews_at' => now()->addDays($periodDays - 12),
                'extra_branches' => 0,
            ],
        );
    }

    /**
     * @return array{main: Branch, east: Branch}
     */
    private function seedBranches(Company $company): array
    {
        $main = Branch::query()->updateOrCreate(
            ['tenant_id' => $company->id, 'slug' => 'main'],
            [
                'name' => 'Main',
                'is_primary' => true,
                'status' => 'live',
                'activated_at' => now()->subDays(30),
                'phone' => '0244000000',
                'address_line' => '12 Oxford Street',
                'city' => 'Accra',
            ],
        );

        $east = Branch::query()->updateOrCreate(
            ['tenant_id' => $company->id, 'slug' => 'east'],
            [
                'name' => 'East',
                'is_primary' => false,
                'status' => 'live',
                'activated_at' => now()->subDays(20),
                'phone' => '0244000001',
                'address_line' => '45 Boundary Road, East Legon',
                'city' => 'Accra',
            ],
        );

        return ['main' => $main, 'east' => $east];
    }

    /**
     * @param  array{main: Branch, east: Branch}  $branches
     * @return array{owner: User, manager: User, cashier: User, designer: User, production: User}
     */
    private function seedUsers(Company $company, array $branches): array
    {
        $definitions = [
            'owner' => [
                'email' => 'growth-owner@demo.test',
                'name' => 'Demo Owner',
                'role' => RoleSlug::ShopOwner,
                'branch' => 'main',
                'can_decide' => true,
                'can_reverse' => true,
            ],
            'manager' => [
                'email' => 'growth-manager@demo.test',
                'name' => 'East Branch Manager',
                'role' => RoleSlug::BranchManager,
                'branch' => 'east',
                'can_decide' => true,
                'can_reverse' => true,
            ],
            'cashier' => [
                'email' => 'growth-cashier@demo.test',
                'name' => 'Main Cashier',
                'role' => RoleSlug::Cashier,
                'branch' => 'main',
                'can_decide' => false,
                'can_reverse' => false,
            ],
            'designer' => [
                'email' => 'growth-designer@demo.test',
                'name' => 'Demo Designer',
                'role' => RoleSlug::Designer,
                'branch' => 'main',
                'can_decide' => false,
                'can_reverse' => false,
            ],
            'production' => [
                'email' => 'growth-production@demo.test',
                'name' => 'Demo Production',
                'role' => RoleSlug::Production,
                'branch' => 'east',
                'can_decide' => false,
                'can_reverse' => false,
            ],
        ];

        $users = [];
        $history = app(PasswordHistoryService::class);

        foreach ($definitions as $key => $definition) {
            $role = Role::query()->where('slug', $definition['role']->value)->firstOrFail();

            $user = User::query()->updateOrCreate(
                ['email' => $definition['email']],
                [
                    'company_id' => $company->id,
                    'branch_id' => $branches[$definition['branch']]->id,
                    'role_id' => $role->id,
                    'name' => $definition['name'],
                    'password' => self::PASSWORD,
                    'is_active' => true,
                    'can_decide_payments' => $definition['can_decide'],
                    'can_reverse_payments' => $definition['can_reverse'],
                    'mfa_enabled' => false,
                    'must_change_password' => false,
                    'email_verified_at' => now(),
                    'failed_login_attempts' => 0,
                    'locked_until' => null,
                ],
            );

            if ($user->passwordHistories()->count() === 0) {
                $history->store($user, self::PASSWORD);
            }

            $users[$key] = $user;
        }

        return $users;
    }

    /**
     * @return array<int, Customer>
     */
    private function seedCustomers(Company $company): array
    {
        $names = [
            'Ama Serwaa', 'Kojo Mensah', 'Efua Boateng', 'Yaw Darko', 'Abena Frimpong',
            'Kofi Asante', 'Akosua Nyarko', 'Kwame Osei', 'Adjoa Poku', 'Fiifi Quarshie',
            'Esi Arthur', 'Nana Agyei', 'Maame Adjei', 'Selorm Dogbe', 'Dzifa Ekpe',
        ];

        $customers = [];

        foreach ($names as $index => $name) {
            $phone = '0244'.str_pad((string) ($index + 1), 5, '0', STR_PAD_LEFT);

            $customers[] = Customer::query()->updateOrCreate(
                ['tenant_id' => $company->id, 'phone' => $phone],
                [
                    'name' => $name,
                    'phone_normalized' => Phone::normalizeGhana($phone),
                    'email' => Str::lower(Str::slug($name, '.')).'@example.com',
                    'notes' => null,
                ],
            );
        }

        return $customers;
    }

    /**
     * @param  array{main: Branch, east: Branch}  $branches
     * @param  array<int, Customer>  $customers
     * @param  array{owner: User, manager: User, cashier: User, designer: User, production: User}  $users
     * @return array<int, PrintOrder>
     */
    private function seedOrders(Company $company, array $branches, array $customers, array $users): array
    {
        $specs = [
            'document_printing' => ['pages' => 12, 'copies' => 2, 'size' => 'a4', 'color' => 'bw', 'binding' => 'spiral', 'has_artwork' => 'ready'],
            'photocopy' => ['pages' => 30, 'copies' => 1, 'size' => 'a4', 'color' => 'bw', 'binding' => 'none', 'has_artwork' => 'ready'],
            'business_cards' => ['quantity' => 250, 'paper_stock' => '300gsm', 'finish' => 'matte', 'sides' => 'double', 'artwork' => 'yes'],
            'flyers' => ['quantity' => 500, 'size' => 'a5', 'paper_stock' => '170gsm', 'sides' => 'double', 'artwork' => 'no'],
            'invitations' => ['quantity' => 100, 'size' => '5x7', 'paper_stock' => 'cardstock', 'sides' => 'double', 'artwork' => 'yes'],
            'banner' => ['dimensions' => '10ft × 4ft', 'material' => 'vinyl', 'indoor_outdoor' => 'outdoor', 'finishing' => 'eyelets', 'artwork' => 'yes'],
            'tshirt' => ['item' => 'tshirt', 'sizes_breakdown' => 'M:5 L:8 XL:3', 'print_position' => 'front', 'colours' => 'black shirt, white print', 'artwork' => 'no'],
            'design' => ['business_name' => 'Demo Client Ltd', 'site_type' => 'business_site', 'pages_needed' => 5, 'features' => ['contact_form', 'gallery'], 'content_ready' => 'yes', 'launch_date' => now()->addDays(21)->toDateString()],
            'other' => ['description' => 'Custom signage package — see instructions.', 'quantity' => 1],
        ];

        $jobTypes = ['document_printing', 'photocopy', 'business_cards', 'flyers', 'invitations', 'banner', 'tshirt', 'design', 'other'];

        // branch, customer, job_type, status, quantity, quoted, due_in_days (negative = overdue), fulfillment, assignee, payment, proof
        $rows = [
            [0, 0, 'document_printing', PrintOrderStatus::NewRequest, 1, 85.00, 3, 'collect', null, 'unpaid', null],
            [0, 1, 'business_cards', PrintOrderStatus::NewRequest, 1, 120.00, 5, 'collect', null, 'unpaid', null],
            [1, 2, 'photocopy', PrintOrderStatus::UnderReview, 1, 40.00, 1, 'collect', null, 'unpaid', null],
            [1, 3, 'flyers', PrintOrderStatus::NeedsInformation, 1, 180.00, -2, 'delivery', null, 'unpaid', null],
            [0, 4, 'banner', PrintOrderStatus::NeedsInformation, 1, 650.00, 0, 'delivery', null, 'unpaid', null],
            [1, 5, 'design', PrintOrderStatus::AwaitingApproval, 1, 2400.00, 14, 'delivery', 'designer', 'unpaid', 'pending'],
            [0, 6, 'business_cards', PrintOrderStatus::AwaitingApproval, 1, 150.00, 4, 'collect', 'designer', 'unpaid', 'changes_requested'],
            [1, 7, 'invitations', PrintOrderStatus::AwaitingApproval, 1, 420.00, 7, 'collect', 'designer', 'partial', 'pending'],
            [0, 8, 'tshirt', PrintOrderStatus::AwaitingApproval, 1, 380.00, 6, 'collect', 'designer', 'unpaid', 'approved'],
            [1, 9, 'design', PrintOrderStatus::Confirmed, 1, 1800.00, 10, 'delivery', 'production', 'paid', 'approved'],
            [0, 10, 'banner', PrintOrderStatus::Confirmed, 1, 700.00, 8, 'collect', 'production', 'partial', null],
            [1, 11, 'document_printing', PrintOrderStatus::Confirmed, 1, 95.00, 2, 'collect', null, 'unpaid', null],
            [0, 12, 'flyers', PrintOrderStatus::Production, 1, 220.00, -1, 'collect', 'production', 'paid', 'approved'],
            [1, 13, 'business_cards', PrintOrderStatus::Production, 1, 160.00, 1, 'collect', 'production', 'claim', null],
            [0, 14, 'photocopy', PrintOrderStatus::Production, 1, 60.00, 0, 'collect', 'production', 'paid', null],
            [1, 0, 'tshirt', PrintOrderStatus::Production, 1, 410.00, 3, 'collect', 'production', 'partial', 'approved'],
            [0, 1, 'other', PrintOrderStatus::Production, 1, 900.00, -3, 'delivery', 'production', 'paid', null],
            [1, 2, 'banner', PrintOrderStatus::ReadyForCollection, 1, 780.00, -2, 'collect', 'production', 'paid', 'approved'],
            [0, 3, 'invitations', PrintOrderStatus::ReadyForCollection, 1, 460.00, 1, 'collect', null, 'claim', 'approved'],
            [1, 4, 'document_printing', PrintOrderStatus::ReadyForCollection, 1, 110.00, 0, 'collect', null, 'paid', null],
            [0, 5, 'business_cards', PrintOrderStatus::Completed, 1, 140.00, -12, 'collect', null, 'paid', 'approved'],
            [1, 6, 'photocopy', PrintOrderStatus::Completed, 1, 75.00, -8, 'collect', null, 'paid', null],
            [0, 7, 'design', PrintOrderStatus::Completed, 1, 2600.00, -20, 'delivery', 'designer', 'paid', 'approved'],
            [1, 8, 'flyers', PrintOrderStatus::Completed, 1, 200.00, -15, 'collect', null, 'reversed', null],
            [0, 9, 'banner', PrintOrderStatus::Cancelled, 1, 500.00, -5, 'collect', null, 'unpaid', null],
        ];

        $orders = [];
        $calculator = app(OrderPaymentCalculator::class);

        foreach ($rows as $index => $row) {
            [$branchIndex, $customerIndex, $jobType, $status, $quantity, $quoted, $dueInDays, $fulfillment, $assignee, $paymentScenario, $proofScenario] = $row;

            $order = PrintOrder::query()->updateOrCreate(
                ['tenant_id' => $company->id, 'reference' => 'GD-'.str_pad((string) ($index + 1), 3, '0', STR_PAD_LEFT)],
                [
                    'branch_id' => $branches[$branchIndex === 0 ? 'main' : 'east']->id,
                    'customer_id' => $customers[$customerIndex]->id,
                    'assigned_to_user_id' => $assignee !== null ? $users[$assignee]->id : null,
                    'status' => $status,
                    'job_type' => $jobType,
                    'quantity' => $quantity,
                    'specifications' => $specs[$jobType] ?? [],
                    'instructions' => null,
                    'fulfillment_preference' => $fulfillment,
                    'requested_deadline_at' => now()->addDays($dueInDays)->setTime(15, 0),
                    'confirmed_deadline_at' => in_array($status, [PrintOrderStatus::Confirmed, PrintOrderStatus::Production, PrintOrderStatus::ReadyForCollection, PrintOrderStatus::Completed], true)
                        ? now()->addDays(max(0, $dueInDays))->setTime(15, 0)
                        : null,
                    'quoted_amount' => $quoted,
                    'currency' => 'GHS',
                    'payment_status' => 'unpaid',
                    'amount_paid' => 0,
                    'consent_at' => in_array($status, [PrintOrderStatus::Confirmed, PrintOrderStatus::Production, PrintOrderStatus::ReadyForCollection, PrintOrderStatus::Completed], true) ? now()->subDays(5) : null,
                    'consent_text' => in_array($status, [PrintOrderStatus::Confirmed, PrintOrderStatus::Production, PrintOrderStatus::ReadyForCollection, PrintOrderStatus::Completed], true) ? 'Customer accepted the quotation and proof.' : null,
                ],
            );

            if ($order->tracking_token === null) {
                $order->forceFill(['tracking_token' => Str::random(48)])->save();
            }

            if ($order->wasRecentlyCreated) {
                $order->statusHistories()->create([
                    'tenant_id' => $company->id,
                    'print_order_id' => $order->id,
                    'from_status' => $status === PrintOrderStatus::NewRequest ? null : PrintOrderStatus::NewRequest,
                    'to_status' => $status,
                    'changed_by_user_id' => $users['owner']->id,
                    'note' => 'Demo order seeded',
                ]);
            }

            $this->seedOrderPayments($company, $order, $quoted, $paymentScenario, $users, $index);
            $calculator->recalculate($order->fresh() ?? $order);

            if ($paymentScenario === 'paid') {
                DB::transaction(fn () => app(OrderReceiptService::class)->sync($order->fresh() ?? $order, $users['cashier']));
            }

            if ($proofScenario !== null) {
                $this->seedProof($company, $order, $proofScenario);
            }

            $orders[] = $order;
        }

        return $orders;
    }

    /**
     * @param  array{owner: User, manager: User, cashier: User, designer: User, production: User}  $users
     */
    private function seedOrderPayments(Company $company, PrintOrder $order, float $quoted, string $scenario, array $users, int $index): void
    {
        $tag = 'GD-'.str_pad((string) ($index + 1), 3, '0', STR_PAD_LEFT);

        $payment = function (string $reference, float $amount, PaymentMethod $method, PaymentRecordingStatus $status, ?User $recordedBy = null, ?string $notes = null) use ($company, $order, $index): OrderPayment {
            return OrderPayment::query()->updateOrCreate(
                ['tenant_id' => $company->id, 'reference' => $reference],
                [
                    'print_order_id' => $order->id,
                    'amount' => $amount,
                    'currency' => 'GHS',
                    'method' => $method,
                    'paid_at' => now()->subDays(max(0, 5 - $index % 5)),
                    'recorded_by_user_id' => $recordedBy?->id,
                    'notes' => $notes,
                    'recording_status' => $status,
                    'entry_type' => 'payment',
                    'gateway' => 'manual',
                ],
            );
        };

        switch ($scenario) {
            case 'paid':
                $deposit = round($quoted * 0.3, 2);
                $payment($tag.'-PAY-1', $deposit, PaymentMethod::MobileMoney, PaymentRecordingStatus::Confirmed, $users['cashier'], 'MoMo deposit');
                $payment($tag.'-PAY-2', round($quoted - $deposit, 2), PaymentMethod::Cash, PaymentRecordingStatus::Recorded, $users['cashier'], 'Balance on collection');
                break;

            case 'partial':
                $payment($tag.'-PAY-1', round($quoted * 0.4, 2), PaymentMethod::Cash, PaymentRecordingStatus::Recorded, $users['cashier'], 'Part payment');
                break;

            case 'claim':
                $payment($tag.'-PAY-1', $quoted, PaymentMethod::MobileMoney, PaymentRecordingStatus::AwaitingConfirmation, null, 'Customer claims MoMo payment — awaiting confirmation');
                break;

            case 'rejected':
                $payment($tag.'-PAY-1', $quoted, PaymentMethod::MobileMoney, PaymentRecordingStatus::Rejected, $users['cashier'], 'Rejected: sender number does not match customer');
                break;

            case 'reversed':
                $original = $payment($tag.'-PAY-1', $quoted, PaymentMethod::Cash, PaymentRecordingStatus::Reversed, $users['cashier'], 'Cash payment later refunded');

                OrderPayment::query()->updateOrCreate(
                    ['tenant_id' => $company->id, 'reference' => 'REV-'.$tag.'-PAY-1'],
                    [
                        'print_order_id' => $order->id,
                        'amount' => $quoted,
                        'currency' => 'GHS',
                        'method' => PaymentMethod::Cash,
                        'paid_at' => now(),
                        'recorded_by_user_id' => $users['owner']->id,
                        'reference' => 'REV-'.$tag.'-PAY-1',
                        'notes' => 'Reversal of payment '.$tag.'-PAY-1: customer cancelled before production',
                        'recording_status' => PaymentRecordingStatus::Reversed,
                        'entry_type' => 'reversal',
                        'reverses_payment_id' => $original->id,
                        'gateway' => 'manual',
                    ],
                );
                break;
        }
    }

    private function seedProof(Company $company, PrintOrder $order, string $status): void
    {
        OrderProof::query()->updateOrCreate(
            ['tenant_id' => $company->id, 'print_order_id' => $order->id, 'version' => 1],
            [
                'disk' => 'tenant_files',
                'path' => 'tenants/demo/proofs/order-'.$order->id.'-v1.jpg',
                'original_name' => 'proof-v1.jpg',
                'status' => $status,
                'customer_comment' => $status === 'changes_requested' ? 'Please make the headline larger and fix the phone number.' : null,
                'sent_at' => now()->subDays(3),
                'responded_at' => $status === 'pending' ? null : now()->subDays(1),
            ],
        );
    }

    /**
     * @param  array<int, Customer>  $customers
     * @param  array<int, PrintOrder>  $orders
     */
    private function seedCommercialDocuments(Company $company, array $customers, array $orders): void
    {
        // Quotation + invoice exist on Growth; link them to the website job.
        $websiteOrder = collect($orders)->firstWhere('job_type', 'design');
        $customer = $websiteOrder?->customer ?? $customers[0];

        if ($websiteOrder === null) {
            return;
        }

        $lineItems = [
            ['description' => 'Business website — '.($websiteOrder->jobType?->name ?? 'Website & digital design'), 'qty' => 1, 'unit_price' => (float) $websiteOrder->quoted_amount],
        ];

        $quotation = Quotation::query()->updateOrCreate(
            ['tenant_id' => $company->id, 'reference' => 'GD-QT-0001'],
            [
                'print_order_id' => $websiteOrder->id,
                'customer_id' => $customer->id,
                'status' => 'sent',
                'subtotal' => (float) $websiteOrder->quoted_amount,
                'total' => (float) $websiteOrder->quoted_amount,
                'currency' => 'GHS',
                'line_items' => $lineItems,
                'valid_until' => now()->addDays(14),
                'sent_at' => now()->subDays(6),
            ],
        );

        Invoice::query()->updateOrCreate(
            ['tenant_id' => $company->id, 'reference' => 'GD-INV-0001'],
            [
                'print_order_id' => $websiteOrder->id,
                'customer_id' => $customer->id,
                'quotation_id' => $quotation->id,
                'status' => 'issued',
                'subtotal' => (float) $websiteOrder->quoted_amount,
                'total' => (float) $websiteOrder->quoted_amount,
                'currency' => 'GHS',
                'line_items' => $lineItems,
                'notes' => '50% deposit required before design work begins.',
                'issued_at' => now()->subDays(5),
                'due_at' => now()->addDays(9),
            ],
        );
    }

    /**
     * @param  array{main: Branch, east: Branch}  $branches
     * @param  array{owner: User, manager: User, cashier: User, designer: User, production: User}  $users
     */
    private function seedStaffAssignments(Company $company, array $branches, array $users): void
    {
        foreach (['designer' => ['main', RoleSlug::Designer], 'production' => ['east', RoleSlug::Production]] as $key => [$branchKey, $roleSlug]) {
            $user = $users[$key];

            StaffBranchAssignment::query()->updateOrCreate(
                ['user_id' => $user->id, 'branch_id' => $branches[$branchKey]->id, 'role_id' => $user->role_id],
                [
                    'tenant_id' => $company->id,
                    'role_id' => Role::query()->where('slug', $roleSlug->value)->firstOrFail()->id,
                    'is_active' => true,
                    'activated_at' => now()->subDays(10),
                    'deactivated_at' => null,
                    'deactivated_by_user_id' => null,
                ],
            );
        }
    }

    private function printLogins(): void
    {
        if ($this->command === null) {
            return;
        }

        $this->command->info('Growth Demo Prints is ready.');
        $this->command->info('Login URL: '.route('login'));
        $this->command->table(
            ['Role', 'Email', 'Password'],
            [
                ['Owner', 'growth-owner@demo.test', self::PASSWORD],
                ['Branch Manager (East)', 'growth-manager@demo.test', self::PASSWORD],
                ['Cashier (Main)', 'growth-cashier@demo.test', self::PASSWORD],
                ['Designer', 'growth-designer@demo.test', self::PASSWORD],
                ['Production', 'growth-production@demo.test', self::PASSWORD],
            ],
        );
    }
}
