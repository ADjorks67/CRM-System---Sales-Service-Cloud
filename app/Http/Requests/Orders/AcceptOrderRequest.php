<?php

namespace App\Http\Requests\Orders;

use App\Enums\PrintOrderStatus;
use App\Models\PrintOrder;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class AcceptOrderRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        /** @var PrintOrder|null $order */
        $order = $this->route('order');
        $user = $this->user();

        return $user !== null
            && $order !== null
            && $user->can('transitionStatus', [$order, PrintOrderStatus::Confirmed])
            && $user->can('confirmPrice', $order);
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'quoted_amount' => ['required', 'numeric', 'min:0'],
            'confirmed_deadline_at' => ['nullable', 'date'],
            'customer_note' => ['nullable', 'string', 'max:2000'],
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
