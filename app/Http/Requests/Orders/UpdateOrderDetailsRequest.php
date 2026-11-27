<?php

namespace App\Http\Requests\Orders;

use App\Enums\RoleSlug;
use App\Models\JobType;
use App\Models\PrintOrder;
use App\Services\JobTypes\JobTypeCatalog;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\Validation\Validator as ValidatorInstance;

class UpdateOrderDetailsRequest extends FormRequest
{
    private ?JobType $jobType = null;

    /**
     * @var array<string, mixed>|null
     */
    private ?array $cleanedSpecifications = null;

    public function authorize(): bool
    {
        /** @var PrintOrder|null $order */
        $order = $this->route('order');

        $user = $this->user();

        return $user !== null
            && ($user->isShopOwner() || $user->hasRole(RoleSlug::ShopAssistant) || $user->hasRole(RoleSlug::BranchManager))
            && $user->can('update', $order);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'job_type' => ['required', 'string', 'max:60'],
            'quantity' => ['nullable', 'integer', 'min:1', 'max:100000'],
            'specifications' => ['nullable', 'array'],
            'spec_files' => ['nullable', 'array'],
            'spec_files.*' => [
                'file',
                'max:102400',
                'extensions:pdf,doc,docx,ppt,pptx,xls,xlsx,jpg,jpeg,png,webp,heic,heif,cdr,psd,ai,eps,svg',
            ],
            'instructions' => ['nullable', 'string', 'max:5000'],
            'fulfillment_preference' => ['nullable', 'string', Rule::in(['collect', 'delivery'])],
        ];
    }

    public function withValidator(ValidatorInstance $validator): void
    {
        $validator->after(function (ValidatorInstance $validator): void {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }

            /** @var PrintOrder $order */
            $order = $this->route('order');
            $catalog = app(JobTypeCatalog::class);
            $type = $catalog->findForTenant((int) $order->tenant_id, (string) $this->input('job_type'));

            if ($type === null) {
                $validator->errors()->add('job_type', 'Choose a valid job type.');

                return;
            }

            $this->jobType = $type;

            if ($type->uses_quantity && $this->input('quantity') === null) {
                $validator->errors()->add('quantity', 'Quantity is required for this job type.');
            }

            try {
                // Staff edits keep unknown keys (e.g. fields removed from the
                // definition after orders existed) instead of rejecting them.
                $cleaned = $catalog->cleanValues($type, (array) $this->input('specifications', []), rejectUnknown: false);
            } catch (ValidationException $exception) {
                foreach ($exception->errors() as $key => $messages) {
                    foreach ($messages as $message) {
                        $validator->errors()->add($key, $message);
                    }
                }

                return;
            }

            // File fields: keep the existing filename unless a new upload is
            // provided; required file fields need one or the other.
            $existingSpecs = $order->specifications ?? [];
            $submittedSpecs = (array) $this->input('specifications', []);

            foreach ($catalog->fields($type) as $field) {
                if ($field['type'] !== 'file' || ! $catalog->isFieldVisible($field, $submittedSpecs)) {
                    continue;
                }

                $key = $field['key'];
                $existing = $existingSpecs[$key] ?? null;

                if ($this->file("spec_files.{$key}") === null && is_string($existing) && trim($existing) !== '') {
                    $cleaned[$key] = trim($existing);
                }

                $hasValue = isset($cleaned[$key]) && filled($cleaned[$key]);
                $hasUpload = $this->file("spec_files.{$key}") !== null;

                if ($field['required'] && ! $hasValue && ! $hasUpload) {
                    $validator->errors()->add("specifications.{$key}", $field['label'].' is required.');
                }
            }

            $this->cleanedSpecifications = $cleaned === [] ? null : $cleaned;
        });
    }

    public function resolvedJobType(): ?JobType
    {
        return $this->jobType;
    }

    /**
     * @return array<string, mixed>|null
     */
    public function cleanedSpecifications(): ?array
    {
        return $this->cleanedSpecifications;
    }
}
