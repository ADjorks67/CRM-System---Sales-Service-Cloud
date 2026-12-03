<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class GdprSubjectRequest extends FormRequest
{
    public function authorize(): bool
    {
        $user = $this->user();

        if ($user === null) {
            return false;
        }

        return $this->routeIs('gdpr.anonymize')
            ? $user->can('manageGdprAnonymize')
            : $user->can('manageGdpr');
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $rules = [
            'subject_type' => ['required', 'string', Rule::in(['customer', 'user'])],
            'subject_id' => ['required', 'integer', 'min:1'],
        ];

        if ($this->routeIs('gdpr.anonymize')) {
            $rules['confirmation'] = ['required', 'string', 'in:ANONYMIZE'];
        }

        return $rules;
    }
}
