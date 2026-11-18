<?php

namespace App\Http\Requests\Public;

use App\Models\Company;
use App\Services\Slots\SlotAvailabilityService;
use App\Support\Phone;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\Validation\Validator;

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
        if (! is_array($specs)) {
            $specs = [];
        }

        $cleaned = collect($specs)
            ->only([
                'size', 'size_other',
                'paper_type', 'paper_type_other',
                'color', 'color_other',
                'sides', 'sides_other',
                'finishing', 'finishing_other',
            ])
            ->map(fn ($value) => is_string($value) ? trim($value) : $value)
            ->filter(fn ($value) => $value !== null && $value !== '')
            ->all();

        $jobTypeOther = trim((string) $this->input('job_type_other', ''));
        if ($this->input('job_type') === 'other' && $jobTypeOther !== '') {
            $cleaned['job_type_other'] = $jobTypeOther;
        }

        $deliveryAddress = trim((string) $this->input('delivery_address', ''));
        if ($this->input('fulfillment_preference') === 'delivery' && $deliveryAddress !== '') {
            $cleaned['delivery_address'] = $deliveryAddress;
        }

        $this->merge([
            'job_type_other' => $jobTypeOther !== '' ? $jobTypeOther : null,
            'delivery_address' => $deliveryAddress !== '' ? $deliveryAddress : null,
            'specifications' => $cleaned === [] ? null : $cleaned,
        ]);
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
            'job_type_other' => ['nullable', 'required_if:job_type,other', 'string', 'max:200'],
            'delivery_address' => ['nullable', 'required_if:fulfillment_preference,delivery', 'string', 'max:500'],
            'specifications' => ['nullable', 'array'],
            'specifications.size' => ['nullable', 'string', 'max:80'],
            'specifications.size_other' => ['nullable', 'required_if:specifications.size,other', 'required_if:specifications.size,custom', 'string', 'max:120'],
            'specifications.paper_type' => ['nullable', 'string', 'max:80'],
            'specifications.paper_type_other' => ['nullable', 'required_if:specifications.paper_type,other', 'string', 'max:120'],
            'specifications.color' => ['nullable', 'string', 'max:40'],
            'specifications.color_other' => ['nullable', 'required_if:specifications.color,other', 'string', 'max:120'],
            'specifications.sides' => ['nullable', 'string', 'max:40'],
            'specifications.sides_other' => ['nullable', 'required_if:specifications.sides,other', 'string', 'max:120'],
            'specifications.finishing' => ['nullable', 'string', 'max:120'],
            'specifications.finishing_other' => ['nullable', 'required_if:specifications.finishing,other', 'string', 'max:120'],
            'specifications.job_type_other' => ['nullable', 'string', 'max:200'],
            'specifications.delivery_address' => ['nullable', 'string', 'max:500'],
            'instructions' => ['nullable', 'string', 'max:5000'],
            'fulfillment_preference' => ['nullable', 'string', Rule::in(['collect', 'delivery'])],
            'requested_deadline_at' => ['nullable', 'date', 'after:now'],
            'consent' => ['accepted'],
            'website' => ['prohibited'],
            'files' => ['nullable', 'array', 'max:10'],
            'files.*' => [
                'file',
                'max:102400', // 100 MB
                'extensions:pdf,doc,docx,ppt,pptx,xls,xlsx,jpg,jpeg,png,webp,heic,heif,cdr,psd,ai,eps,svg',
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
            'files.*.uploaded' => 'That file did not reach the server. Try again, or use PDF, Word, JPG, or PNG under 100 MB.',
            'files.*.extensions' => 'Unsupported file type. Use PDF, Word, images, or common design formats.',
            'files.*.max' => 'Each file must be 100 MB or smaller.',
            'requested_deadline_at.after' => 'Choose a collection time in the future.',
            'job_type_other.required_if' => 'Please describe what you need printed.',
            'delivery_address.required_if' => 'Please enter the delivery address.',
            'specifications.size_other.required_if' => 'Please describe the size.',
            'specifications.paper_type_other.required_if' => 'Please describe the material.',
            'specifications.color_other.required_if' => 'Please describe the colour.',
            'specifications.sides_other.required_if' => 'Please describe the sides.',
            'specifications.finishing_other.required_if' => 'Please describe the finishing.',
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            $value = $this->input('requested_deadline_at');
            if (! is_string($value) || trim($value) === '') {
                return;
            }

            $shop = Company::query()->where('slug', $this->route('shop'))->first();
            if ($shop === null) {
                return;
            }

            try {
                $when = Carbon::parse($value, 'Africa/Accra');
            } catch (\Throwable) {
                $validator->errors()->add('requested_deadline_at', 'Choose a valid pickup date and time.');

                return;
            }

            if (! app(SlotAvailabilityService::class)->isAvailable($shop, $when)) {
                $contact = $shop->phone ?: (($shop->settings['momo_number'] ?? null) ?: null);
                $hint = $contact
                    ? " That slot is full or unavailable. Choose another day or time, or contact the shop on {$contact}."
                    : ' That slot is full or unavailable. Choose another day or time, or contact the shop.';

                $validator->errors()->add('requested_deadline_at', trim($hint));
            }
        });
    }
}
