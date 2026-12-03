<?php

namespace App\Http\Requests;

use App\Enums\EmailDocumentType;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class EmailDraftRequest extends FormRequest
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
            'documentable_type' => [
                'nullable',
                'string',
                Rule::in(EmailDocumentType::aliases()),
                'required_with:documentable_id',
            ],
            'documentable_id' => ['nullable', 'integer', 'min:1', 'required_with:documentable_type'],
        ];
    }
}
