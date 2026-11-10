<?php

namespace App\Http\Requests\Public;

use App\Support\Phone;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class StorePublicOrderRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $phone = (string) $this->input('phone', '');
        $normalized = $phone !== '' ? Phone::normalizeGhana($phone) : 'unknown';
        $key = 'public-order:'.sha1($this->ip().'|'.$normalized);

        if (RateLimiter::tooManyAttempts($key, 5)) {
            throw ValidationException::withMessages([
                'phone' => 'Too many order attempts from this phone or network. Please try again later.',
            ]);
        }

        RateLimiter::hit($key, 3600);

        $specs = $this->input('specifications');
        if (is_array($specs)) {
            $cleaned = collect($specs)
                ->only(['size', 'paper_type', 'color', 'sides', 'finishing'])
                ->map(fn ($value) => is_string($value) ? trim($value) : $value)
                ->filter(fn ($value) => $value !== null && $value !== '')
                ->all();

            $this->merge([
                'specifications' => $cleaned === [] ? null : $cleaned,
            ]);
        }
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
            'specifications.size' => ['nullable', 'string', 'max:80'],
            'specifications.paper_type' => ['nullable', 'string', 'max:80'],
            'specifications.color' => ['nullable', 'string', 'max:40'],
            'specifications.sides' => ['nullable', 'string', 'max:40'],
            'specifications.finishing' => ['nullable', 'string', 'max:120'],
            'instructions' => ['nullable', 'string', 'max:5000'],
            'fulfillment_preference' => ['nullable', 'string', Rule::in(['collect', 'delivery'])],
            'requested_deadline_at' => ['nullable', 'date', 'after:now'],
            'consent' => ['accepted'],
            'website' => ['prohibited'],
            'files' => ['nullable', 'array', 'max:10'],
            'files.*' => [
                'file',
                'max:20480',
                'mimes:pdf,doc,docx,ppt,pptx,xls,xlsx,jpg,jpeg,png,webp,heic,heif,cdr,psd,ai,eps,svg',
            ],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'consent.accepted' => 'Please confirm you agree so the shop can process your order.',
            'files.*.mimes' => 'Unsupported file type. Use PDF, Word, images, or common design formats.',
            'files.*.max' => 'Each file must be 20 MB or smaller.',
            'requested_deadline_at.after' => 'Choose a collection time in the future.',
        ];
    }
}
