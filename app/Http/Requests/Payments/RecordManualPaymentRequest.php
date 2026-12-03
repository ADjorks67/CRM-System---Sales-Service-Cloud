<?php

namespace App\Http\Requests\Payments;

use App\Enums\PaymentMethod;
use App\Models\PrintOrder;
use App\Services\Entitlements\EntitlementService;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class RecordManualPaymentRequest extends FormRequest
{
    public function authorize(): bool
    {
        $order = $this->route('order');

        return $this->user()?->can('managePayments', $order) ?? false;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $order = $this->route('order');
        $company = $order instanceof PrintOrder ? $order->tenant : null;
        $hasGrowth = $company !== null && app(EntitlementService::class)->hasGrowth($company);
        $allowedMethods = array_map(
            fn (PaymentMethod $method): string => $method->value,
            PaymentMethod::allowedForPlan($hasGrowth),
        );

        return [
            'amount' => ['required', 'numeric', 'gt:0', 'max:9999999.99'],
            'currency' => ['nullable', 'string', 'size:3'],
            'method' => ['required', Rule::in($allowedMethods)],
            'paid_at' => ['nullable', 'date'],
            'reference' => ['nullable', 'string', 'max:120'],
            'notes' => ['nullable', 'string', 'max:2000'],
            'overpayment_reason' => ['nullable', 'string', 'max:500'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'amount.gt' => 'Enter a payment amount greater than zero.',
            'method.required' => 'Choose how the customer paid.',
        ];
    }
}
