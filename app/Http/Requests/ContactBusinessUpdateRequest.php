<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class ContactBusinessUpdateRequest extends FormRequest
{
    use ContactBusinessPayloadRules;

    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return $this->contactBusinessFieldRules(creating: false);
    }
}
