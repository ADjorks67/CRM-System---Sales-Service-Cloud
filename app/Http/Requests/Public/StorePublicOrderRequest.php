<?php

namespace App\Http\Requests\Public;

use App\Models\Company;
use App\Models\JobType;
use App\Services\JobTypes\JobTypeCatalog;
use App\Services\Slots\SlotAvailabilityService;
use App\Support\Phone;
use App\Support\Uploads\AudioProbe;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\Validation\Validator;

class StorePublicOrderRequest extends FormRequest
{
    private ?JobType $jobType = null;

    /**
     * @var array<string, mixed>|null
     */
    private ?array $cleanedSpecifications = null;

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

        // Keep only scalar / array values; the catalog validates keys and values.
        $cleaned = collect($specs)
            ->map(fn ($value) => is_scalar($value) || is_array($value) ? $value : null)
            ->filter(fn ($value) => $value !== null && $value !== '')
            ->all();

        $deliveryAddress = trim((string) $this->input('delivery_address', ''));

        $this->merge([
            'specifications' => $cleaned === [] ? null : $cleaned,
            'delivery_address' => $deliveryAddress !== '' ? $deliveryAddress : null,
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
            'job_type' => ['required', 'string', 'max:60'],
            'quantity' => ['nullable', 'integer', 'min:1', 'max:100000'],
            'delivery_address' => ['nullable', 'required_if:fulfillment_preference,delivery', 'string', 'max:500'],
            'specifications' => ['nullable', 'array'],
            'spec_files' => ['nullable', 'array'],
            'spec_files.*' => [
                'file',
                'max:51200',
                'extensions:pdf,doc,docx,ppt,pptx,xls,xlsx,jpg,jpeg,png,webp,heic,heif,cdr,psd,ai,eps,svg,txt,csv,mp3,wav,m4a,aac,ogg,webm',
            ],
            'voice_note' => [
                'nullable',
                'file',
                'max:15360', // 15 MB
                'extensions:webm,m4a,mp3,wav,ogg,aac',
            ],
            'instructions' => ['nullable', 'string', 'max:5000'],
            'fulfillment_preference' => ['nullable', 'string', Rule::in(['collect', 'delivery'])],
            'requested_deadline_at' => ['nullable', 'date'],
            'consent' => ['accepted'],
            'website' => ['prohibited'],
            'files' => ['nullable', 'array', 'max:10'],
            'files.*' => [
                'file',
                'max:51200', // 50 MB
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
            'files.*.uploaded' => 'That file did not reach the server. Try again, or use PDF, Word, JPG, or PNG under 50 MB.',
            'files.*.extensions' => 'Unsupported file type. Use PDF, Word, images, or common design formats.',
            'files.*.max' => 'Each file must be 50 MB or smaller.',
            'files.max' => 'You can attach up to 10 files. Please remove some and try again.',
            'spec_files.*.uploaded' => 'That file did not reach the server. Try again.',
            'spec_files.*.extensions' => 'Unsupported file type for that field.',
            'spec_files.*.max' => 'Each file must be 50 MB or smaller.',
            'voice_note.uploaded' => 'The voice note did not reach the server. Try recording or uploading it again.',
            'voice_note.file' => 'The voice note did not upload correctly. Try recording or uploading it again.',
            'voice_note.extensions' => 'Unsupported voice note format. Use WebM, M4A, MP3, WAV, OGG, or AAC audio.',
            'voice_note.max' => 'Voice notes must be 15 MB or smaller. Try a shorter recording.',
            'delivery_address.required_if' => 'Please enter the delivery address.',
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }

            $shop = Company::query()->where('slug', $this->route('shop'))->first();
            if ($shop === null) {
                return;
            }

            $catalog = app(JobTypeCatalog::class);
            $type = $catalog->findForTenant((int) $shop->id, (string) $this->input('job_type'));

            if ($type === null || ! $type->is_active) {
                $validator->errors()->add('job_type', 'Please choose a valid job type.');

                return;
            }

            $this->jobType = $type;

            // Pickup, fulfilment and quantity only apply when the job type uses them.
            if (! $type->uses_pickup) {
                $this->merge([
                    'fulfillment_preference' => null,
                    'requested_deadline_at' => null,
                    'delivery_address' => null,
                ]);
            }

            if (! $type->uses_quantity) {
                $this->merge(['quantity' => 1]);
            } elseif ($this->input('quantity') === null) {
                $validator->errors()->add('quantity', 'Quantity is required.');
            }

            try {
                $cleaned = $catalog->cleanValues($type, (array) $this->input('specifications', []));
            } catch (ValidationException $exception) {
                foreach ($exception->errors() as $key => $messages) {
                    foreach ($messages as $message) {
                        $validator->errors()->add($key, $message);
                    }
                }

                return;
            }

            // File-type fields: require an upload when the field is required.
            foreach ($catalog->fields($type) as $field) {
                if ($field['type'] !== 'file' || ! $this->isFieldVisibleForRequest($catalog, $type, $field)) {
                    continue;
                }

                $hasExisting = isset($cleaned[$field['key']]) && filled($cleaned[$field['key']]);
                $hasUpload = $this->file("spec_files.{$field['key']}") !== null;

                if ($field['required'] && ! $hasExisting && ! $hasUpload) {
                    $validator->errors()->add("specifications.{$field['key']}", $field['label'].' is required.');
                }
            }

            $this->cleanedSpecifications = $cleaned === [] ? null : $cleaned;

            $this->validateVoiceNote($validator);
            $this->validatePickupSlot($validator, $shop, $type);
        });
    }

    private function validateVoiceNote(Validator $validator): void
    {
        $voiceNote = $this->file('voice_note');
        if (! $voiceNote instanceof UploadedFile) {
            return;
        }

        $duration = app(AudioProbe::class)->durationSeconds($voiceNote);
        if ($duration !== null && $duration > 180) {
            $validator->errors()->add(
                'voice_note',
                'Voice notes can be at most 3 minutes. Please record a shorter note or trim the file.'
            );
        }
    }

    public function resolvedJobType(): ?JobType
    {
        return $this->jobType;
    }

    /**
     * Specification values cleaned against the job type's field definitions.
     *
     * @return array<string, mixed>|null
     */
    public function cleanedSpecifications(): ?array
    {
        return $this->cleanedSpecifications;
    }

    private function isFieldVisibleForRequest(JobTypeCatalog $catalog, JobType $type, array $field): bool
    {
        return $catalog->isFieldVisible($field, (array) $this->input('specifications', []));
    }

    private function validatePickupSlot(Validator $validator, Company $shop, JobType $type): void
    {
        if (! $type->uses_pickup) {
            return;
        }

        $value = $this->input('requested_deadline_at');
        if (! is_string($value) || trim($value) === '') {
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
    }
}
