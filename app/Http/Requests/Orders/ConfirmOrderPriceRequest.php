<?php

namespace App\Http\Requests\Orders;

use App\Models\PrintOrder;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ConfirmOrderPriceRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'quoted_amount' => ['required', 'numeric', 'min:0'],
            'change_reason' => [
                Rule::requiredIf(fn (): bool => $this->changesExistingQuote()),
                'nullable',
                'string',
                'max:1000',
            ],
        ];
    }

    private function changesExistingQuote(): bool
    {
        /** @var PrintOrder|null $order */
        $order = $this->route('order');
        $amount = $this->input('quoted_amount');

        return $order?->quoted_amount !== null
            && is_numeric($amount)
            && round((float) $order->quoted_amount, 2) !== round((float) $amount, 2);
    }
}
