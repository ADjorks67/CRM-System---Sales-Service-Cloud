<?php

namespace App\Http\Requests\Shop;

use App\Enums\PrintOrderStatus;
use App\Services\JobTypes\JobTypeCatalog;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class SaveJobTypeRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->isShopOwner() ?? false;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $statusValues = array_map(fn (PrintOrderStatus $status) => $status->value, PrintOrderStatus::cases());

        return [
            'name' => ['required', 'string', 'max:120'],
            'sort_order' => ['nullable', 'integer', 'min:0', 'max:9999'],
            'is_active' => ['nullable', 'boolean'],
            'uses_pickup' => ['nullable', 'boolean'],
            'uses_quantity' => ['nullable', 'boolean'],
            'needs_design_review' => ['nullable', 'boolean'],
            'delivery_label' => ['nullable', 'string', 'max:60'],
            'status_labels' => ['nullable', 'array'],
            'status_labels.*' => ['nullable', 'string', 'max:60'],
            'fields' => ['nullable', 'array', 'max:60'],
            'fields.*.key' => ['nullable', 'string', 'max:60', 'regex:/^[a-zA-Z0-9_-]+$/'],
            'fields.*.label' => ['required', 'string', 'max:120'],
            'fields.*.type' => ['required', 'string', Rule::in(JobTypeCatalog::fieldTypes())],
            'fields.*.options' => ['nullable', 'string', 'max:4000'],
            'fields.*.required' => ['nullable', 'boolean'],
            'fields.*.help' => ['nullable', 'string', 'max:500'],
            'fields.*.show_if_field' => ['nullable', 'string', 'max:60'],
            'fields.*.show_if_equals' => ['nullable', 'string', 'max:120'],
            'fields.*.show_if_in' => ['nullable', 'string', 'max:500'],
        ];
    }

    /**
     * Status label keys must be real order statuses.
     */
    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            $labels = $this->input('status_labels');
            if (! is_array($labels)) {
                return;
            }

            $allowed = array_map(fn (PrintOrderStatus $status) => $status->value, PrintOrderStatus::cases());

            foreach (array_keys($labels) as $key) {
                if (! in_array($key, $allowed, true)) {
                    $validator->errors()->add("status_labels.{$key}", 'Unknown order status.');
                }
            }
        });
    }
}
