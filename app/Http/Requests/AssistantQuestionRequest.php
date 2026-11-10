<?php

namespace App\Http\Requests;

use App\Models\Contact;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class AssistantQuestionRequest extends FormRequest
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
            'question' => ['required', 'string', 'max:2000'],
            // A conversation keeps the contact it was started with.
            'contact_id' => [
                'nullable',
                'integer',
                Rule::prohibitedIf($this->route('conversation') !== null),
                Rule::exists(Contact::class, 'id')->whereNull('deleted_at'),
            ],
        ];
    }

    public function question(): string
    {
        return trim($this->validated('question'));
    }

    public function contact(): ?Contact
    {
        $id = $this->validated('contact_id');

        return $id === null ? null : Contact::query()->find($id);
    }
}
