<?php

namespace App\Http\Requests\Orders;

use App\Enums\PrintOrderStatus;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateOrderStatusRequest extends FormRequest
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
            'status' => ['required', Rule::enum(PrintOrderStatus::class)],
            'note' => ['nullable', 'string', 'max:2000'],
        ];
    }
}
