<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class LostReasonUpdateRequest extends FormRequest
{
    use LostReasonPayloadRules;

    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return $this->lostReasonFieldRules(creating: false);
    }
}
