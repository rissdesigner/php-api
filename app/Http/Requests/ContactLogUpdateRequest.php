<?php

namespace App\Http\Requests;

use App\Models\Contact;
use App\Models\ContactLog;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class ContactLogUpdateRequest extends FormRequest
{
    use ContactLogPayloadRules;

    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return $this->contactLogFieldRules(creating: false);
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            $this->validateParent($validator);
        });
    }

    private function validateParent(Validator $validator): void
    {
        if (! $this->has('parent_id')) {
            return;
        }

        $parentId = $this->input('parent_id');

        if ($parentId === null || $parentId === '') {
            return;
        }

        /** @var Contact $contact */
        $contact = $this->route('contact');

        /** @var ContactLog $log */
        $log = $this->route('log');
        $parent = ContactLog::query()->find($parentId);

        if ($parent === null || $parent->contact_id !== $contact->id || $parent->id === $log->id) {
            $validator->errors()->add('parent_id', __('The selected parent is invalid.'));
        }
    }
}
