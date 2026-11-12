<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class LostReasonStoreRequest extends FormRequest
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
        return $this->lostReasonFieldRules(creating: true);
    }
}
