<?php

namespace App\Http\Requests\Public;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StorePublicOrderRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:120'],
            'phone' => ['required', 'string', 'max:40'],
            'email' => ['nullable', 'email', 'max:255'],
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
            'instructions' => ['nullable', 'string', 'max:5000'],
            'requested_deadline_at' => ['nullable', 'date', 'after:now'],
            'consent' => ['accepted'],
            'website' => ['prohibited'], // honeypot
            'files' => ['nullable', 'array', 'max:10'],
            'files.*' => [
                'file',
                'max:20480',
                'mimes:pdf,doc,docx,ppt,pptx,xls,xlsx,jpg,jpeg,png,webp,heic,heif,cdr,psd,ai,eps,svg',
            ],
        ];
    }
}
