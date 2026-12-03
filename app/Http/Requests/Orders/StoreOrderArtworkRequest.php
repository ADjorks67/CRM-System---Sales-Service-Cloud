<?php

namespace App\Http\Requests\Orders;

use App\Models\PrintOrder;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreOrderArtworkRequest extends FormRequest
{
    public function authorize(): bool
    {
        /** @var PrintOrder|null $order */
        $order = $this->route('order');

        return $this->user()?->can('update', $order) ?? false;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'files' => ['required', 'array', 'min:1', 'max:10'],
            'share_with_customer' => ['required', 'boolean'],
            'customer_label' => ['required', 'string', Rule::in(['finished_work', 'other'])],
            'files.*' => [
                'file',
                'max:51200', // 50 MB
                'extensions:pdf,doc,docx,ppt,pptx,xls,xlsx,jpg,jpeg,png,webp,heic,heif,cdr,psd,ai,eps,svg,mp3,wav,m4a,aac,ogg,webm',
            ],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'files.required' => 'Choose at least one artwork file to upload.',
            'files.*.extensions' => 'Unsupported file type. Use PDF, Word, images, or common design formats.',
            'files.*.max' => 'Each file must be 50 MB or smaller.',
        ];
    }
}
