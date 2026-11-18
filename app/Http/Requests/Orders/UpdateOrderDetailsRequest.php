<?php

namespace App\Http\Requests\Orders;

use App\Enums\RoleSlug;
use App\Models\PrintOrder;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateOrderDetailsRequest extends FormRequest
{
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
            'job_type' => ['required', 'string', Rule::in([
                'document_printing',
                'photocopy',
                'business_cards',
                'flyers',
                'banner',
                'tshirt',
                'invitations',
                'design',
                'other',
            ])],
            'quantity' => ['required', 'integer', 'min:1', 'max:100000'],
            'specifications' => ['nullable', 'array'],
            'specifications.size' => ['nullable', 'string', 'max:80'],
            'specifications.paper_type' => ['nullable', 'string', 'max:80'],
            'specifications.color' => ['nullable', 'string', 'max:40'],
            'specifications.sides' => ['nullable', 'string', 'max:40'],
            'specifications.finishing' => ['nullable', 'string', 'max:120'],
            'instructions' => ['nullable', 'string', 'max:5000'],
            'fulfillment_preference' => ['nullable', 'string', Rule::in(['collect', 'delivery'])],
            'customer_email' => ['nullable', 'email', 'max:255'],
            'customer_name' => ['nullable', 'string', 'max:120'],
            'customer_phone' => ['nullable', 'string', 'max:40'],
        ];
    }
}
