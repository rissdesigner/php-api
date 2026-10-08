<?php

namespace App\Http\Requests;

use App\Models\SalesGoal;
use App\Models\User;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class SalesGoalStoreRequest extends FormRequest
{
    use SalesGoalPayloadRules;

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
            'user_id' => ['required', 'integer', Rule::exists(User::class, 'id')],
            'period' => ['required', 'date_format:Y-m'],
            ...$this->salesGoalFieldRules(),
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            $this->validateWeights($validator);

            if ($validator->errors()->isNotEmpty()) {
                return;
            }

            $exists = SalesGoal::query()
                ->where('user_id', $this->integer('user_id'))
                ->whereDate('period', $this->input('period').'-01')
                ->exists();

            if ($exists) {
                $validator->errors()->add('period', __('There is already a goal for this user and period.'));
            }
        });
    }
}
