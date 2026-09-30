<?php

namespace App\Http\Requests;

use App\Models\LostReason;
use App\Models\Status;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class OpportunityStatusUpdateRequest extends FormRequest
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
            'status_id' => ['required', 'integer', Rule::exists(Status::class, 'id')],
            'lost_reason_id' => ['sometimes', 'nullable', 'integer', Rule::exists(LostReason::class, 'id')],
        ];
    }
}
