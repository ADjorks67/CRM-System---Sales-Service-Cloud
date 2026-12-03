<?php

namespace App\Http\Requests\Payments;

use App\Models\OrderPayment;
use Illuminate\Foundation\Http\FormRequest;

class ReversePaymentRequest extends FormRequest
{
    public function authorize(): bool
    {
        /** @var OrderPayment $payment */
        $payment = $this->route('payment');

        return $this->user()?->can('reversePayments', $payment->printOrder) ?? false;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'reason' => ['required', 'string', 'min:10', 'max:500'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'reason.min' => 'Give a reason for the reversal (at least 10 characters).',
        ];
    }
}
