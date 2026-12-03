<?php

namespace App\Http\Requests\Orders;

use App\Enums\PrintOrderStatus;
use App\Models\PrintOrder;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateOrderStatusRequest extends FormRequest
{
    public function authorize(): bool
    {
        /** @var PrintOrder|null $order */
        $order = $this->route('order');
        $status = PrintOrderStatus::tryFrom((string) $this->input('status'));

        return $this->user() !== null
            && $order !== null
            && $status !== null
            && $this->user()->can('transitionStatus', [$order, $status]);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'status' => ['required', Rule::enum(PrintOrderStatus::class)],
            'note' => ['nullable', 'string', 'max:2000'],
            'override_reason' => ['nullable', 'string', 'max:2000'],
            'collection_confirmed' => ['exclude_unless:status,completed', 'required', 'accepted'],
        ];
    }
}
