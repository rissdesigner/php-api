<?php

namespace App\Http\Requests;

use App\Models\User;
use Illuminate\Validation\Rule;

class SalesGoalComplianceRequest extends SalesGoalSummaryRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            ...parent::rules(),
            'user_id' => ['required', 'integer', Rule::exists(User::class, 'id')],
        ];
    }
}
