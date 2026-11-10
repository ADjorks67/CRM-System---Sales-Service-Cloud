<?php

namespace App\Http\Requests\Setup;

use Illuminate\Foundation\Http\FormRequest;

class ShopSetupWizardRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null && $this->user()->company_id !== null;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'shop_name' => ['required', 'string', 'max:120'],
            'slug' => ['required', 'string', 'max:80', 'alpha_dash', 'unique:companies,slug,'.$this->user()->company_id],
            'branch_name' => ['required', 'string', 'max:120'],
            'branch_phone' => ['nullable', 'string', 'max:40'],
            'branch_city' => ['nullable', 'string', 'max:120'],
            'opening_hours' => ['nullable', 'string', 'max:255'],
            'momo_network' => ['nullable', 'string', 'max:80'],
            'momo_number' => ['nullable', 'string', 'max:40'],
            'momo_account_name' => ['nullable', 'string', 'max:120'],
        ];
    }
}
