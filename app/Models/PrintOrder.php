<?php

namespace App\Models;

use App\Enums\PaymentRecordingStatus;
use App\Enums\PrintOrderStatus;
use App\Models\Concerns\BelongsToTenant;
use App\Services\JobTypes\JobTypeCatalog;
use App\Support\RelataLabels;
use Database\Factories\PrintOrderFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

#[Fillable([
    'tenant_id',
    'branch_id',
    'assigned_to_user_id',
    'customer_id',
    'reference',
    'tracking_token',
    'status',
    'job_type',
    'quantity',
    'specifications',
    'original_request',
    'instructions',
    'fulfillment_preference',
    'requested_deadline_at',
    'confirmed_deadline_at',
    'quoted_amount',
    'deposit_override_percent',
    'amount_paid',
    'currency',
    'payment_status',
    'next_action',
    'consent_at',
    'consent_text',
    'customer_note',
    'voice_note_summary',
    'customer_view_reviewed_at',
    'customer_view_reviewed_by_user_id',
    'customer_view_fingerprint',
])]
class PrintOrder extends Model
{
    /** @use HasFactory<PrintOrderFactory> */
    use BelongsToTenant, HasFactory;

    protected function casts(): array
    {
        return [
            'status' => PrintOrderStatus::class,
            'specifications' => 'array',
            'original_request' => 'array',
            'requested_deadline_at' => 'datetime',
            'confirmed_deadline_at' => 'datetime',
            'quoted_amount' => 'decimal:2',
            'deposit_override_percent' => 'decimal:2',
            'amount_paid' => 'decimal:2',
            'consent_at' => 'datetime',
            'customer_view_reviewed_at' => 'datetime',
        ];
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    public function assignedTo(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_to_user_id');
    }

    public function customerViewReviewedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'customer_view_reviewed_by_user_id');
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function files(): HasMany
    {
        return $this->hasMany(OrderFile::class);
    }

    public function payments(): HasMany
    {
        return $this->hasMany(OrderPayment::class);
    }

    public function statusHistories(): HasMany
    {
        return $this->hasMany(OrderStatusHistory::class);
    }

    public function proofs(): HasMany
    {
        return $this->hasMany(OrderProof::class);
    }

    /**
     * The newest proof version sent to the customer, if any.
     */
    public function latestProof(): ?OrderProof
    {
        return $this->proofs()->withoutGlobalScopes()->orderByDesc('version')->first();
    }

    /**
     * Whether this job needs a design proof before production: the job type
     * requires a design review, or the customer told us they do not have
     * print-ready artwork.
     */
    public function requiresDesignProof(): bool
    {
        if ($this->jobTypeDefinition()?->needs_design_review) {
            return true;
        }

        $specs = $this->specifications ?? [];
        foreach (['has_artwork', 'artwork'] as $key) {
            if (array_key_exists($key, $specs) && $specs[$key] !== null && $specs[$key] !== '') {
                if ($key === 'has_artwork') {
                    // 'ready' means the customer has a finished design; the
                    // legacy 'yes' mapped to the same answer before migration.
                    return ! in_array($specs[$key], ['ready', 'yes'], true);
                }

                return $specs[$key] !== 'yes';
            }
        }

        return false;
    }

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Company::class, 'tenant_id');
    }

    public function jobType(): BelongsTo
    {
        return $this->belongsTo(JobType::class, 'job_type', 'key');
    }

    /**
     * The job type definition for this order, including deactivated types so
     * historical orders remain readable.
     */
    public function jobTypeDefinition(): ?JobType
    {
        return app(JobTypeCatalog::class)->findForTenant((int) $this->tenant_id, (string) $this->job_type);
    }

    /**
     * Display name of the job type (custom names included).
     */
    protected function jobTypeName(): Attribute
    {
        return Attribute::get(fn (): string => $this->jobTypeDefinition()?->name
            ?? RelataLabels::label('job_type', (string) $this->job_type));
    }

    /**
     * Human-readable label => value rows for a specification set, using the
     * job type's field definitions. Unknown/legacy keys fall back to generic
     * labels so old orders still display.
     *
     * @param  array<string, mixed>|null  $specifications
     * @return array<string, string>
     */
    public function specDisplayRows(?array $specifications = null, ?JobType $type = null): array
    {
        $catalog = app(JobTypeCatalog::class);
        $specs = $specifications ?? $this->specifications ?? [];
        $type ??= $this->jobTypeDefinition();

        $rows = [];
        $used = [];

        if ($type !== null) {
            foreach ($catalog->fields($type) as $field) {
                $key = $field['key'];
                $value = $specs[$key] ?? null;

                if ($value === null || $value === '' || $value === []) {
                    continue;
                }

                $display = $catalog->displayValue($field, $value);
                $otherKey = $key.'_other';
                $other = $specs[$otherKey] ?? null;
                if (is_string($other) && trim($other) !== '') {
                    $display .= ' ('.trim($other).')';
                    $used[$otherKey] = true;
                }

                $rows[$field['label']] = $display;
                $used[$key] = true;
            }
        }

        foreach ($specs as $key => $value) {
            if (isset($used[$key]) || $value === null || $value === '' || $value === []) {
                continue;
            }

            if (is_array($value)) {
                $value = implode(', ', array_map('strval', $value));
            }

            if (! is_scalar($value)) {
                continue;
            }

            $rows[Str::headline(str_replace('_other', '', (string) $key))] = RelataLabels::label((string) $key, (string) $value);
        }

        return $rows;
    }

    /**
     * Display rows for the customer's original (never-edited) submission.
     *
     * @return array<string, string>
     */
    public function originalRequestSpecRows(): array
    {
        $snapshot = $this->originalRequest();
        $catalog = app(JobTypeCatalog::class);
        $type = $catalog->findForTenant(
            (int) $this->tenant_id,
            (string) ($snapshot['job_type'] ?? $this->job_type),
        );

        return $this->specDisplayRows($snapshot['specifications'] ?? [], $type);
    }

    /**
     * The customer's original submission, snapshotted at intake and never
     * overwritten by staff edits to the agreed details.
     *
     * @return array<string, mixed>|null
     */
    public function originalRequest(): ?array
    {
        $snapshot = $this->original_request;

        if (is_array($snapshot) && $snapshot !== []) {
            return $snapshot;
        }

        // Orders predating the snapshot column: reconstruct from live fields.
        return [
            'job_type' => $this->job_type,
            'quantity' => $this->quantity,
            'specifications' => $this->specifications,
            'instructions' => $this->instructions,
            'fulfillment_preference' => $this->fulfillment_preference,
            'requested_deadline_at' => $this->requested_deadline_at?->toIso8601String(),
            'source' => 'legacy',
        ];
    }

    public function balanceDue(): string
    {
        $quoted = (float) ($this->quoted_amount ?? 0);
        $paid = (float) $this->amount_paid;

        return number_format(max(0, $quoted - $paid), 2, '.', '');
    }

    public function amountPaidFormatted(): string
    {
        return number_format((float) $this->amount_paid, 2, '.', '');
    }

    public function isFullyPaid(): bool
    {
        $quoted = (float) ($this->quoted_amount ?? 0);
        $paid = (float) $this->amount_paid;

        return $quoted > 0 && $paid + 0.009 >= $quoted;
    }

    /**
     * True when a real payment or undecided claim exists on the order.
     * Rejected claims and reversed payments do not count, so they never
     * lock price changes or mark the order as paid.
     */
    public function hasPaymentLock(): bool
    {
        return $this->payments()
            ->where('entry_type', 'payment')
            ->whereIn('recording_status', [
                PaymentRecordingStatus::Recorded->value,
                PaymentRecordingStatus::Confirmed->value,
                PaymentRecordingStatus::AwaitingConfirmation->value,
            ])
            ->exists();
    }
}
