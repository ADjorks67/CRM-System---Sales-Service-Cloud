<?php

namespace App\Http\Requests\Orders;

use App\Models\OrderFile;
use App\Models\PrintOrder;
use Illuminate\Foundation\Http\FormRequest;

class UpdateOrderFileVisibilityRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        /** @var PrintOrder|null $order */
        $order = $this->route('order');
        /** @var OrderFile|null $file */
        $file = $this->route('file');

        return $this->user() !== null
            && $order !== null
            && $file !== null
            && $this->user()->can('update', $order)
            && (int) $file->print_order_id === (int) $order->id
            && (int) $file->tenant_id === (int) $order->tenant_id
            && $file->source !== 'customer';
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'share_with_customer' => ['required', 'boolean'],
            'customer_label' => ['required', 'string', 'in:finished_work,proof,receipt,other'],
        ];
    }
}
