<?php

namespace App\Http\Requests\Auth;

use App\Rules\NotRecentPassword;
use App\Rules\PasswordComplexity;
use Illuminate\Foundation\Http\FormRequest;

class ForcePasswordChangeRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->must_change_password === true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'password' => ['required', 'confirmed', new PasswordComplexity, new NotRecentPassword($this->user())],
        ];
    }
}
