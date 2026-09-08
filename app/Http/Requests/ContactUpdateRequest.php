<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class ContactUpdateRequest extends FormRequest
{
    use ContactPayloadRules;

    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return array_merge(
            $this->contactFieldRules(creating: false),
            $this->phoneFieldRules(),
            ['addresses' => ['sometimes', 'array']],
            $this->addressFieldRules('addresses.*'),
            $this->eventFieldRules(),
            $this->relatedContactFieldRules(),
        );
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            $this->validateAddressListStates($validator);
            $this->validateContactBusiness($validator);
        });
    }
}
