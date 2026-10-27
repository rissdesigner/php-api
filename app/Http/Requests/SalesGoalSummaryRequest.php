<?php

namespace App\Http\Requests;

use App\Models\User;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;

class SalesGoalSummaryRequest extends FormRequest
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
            'period' => ['sometimes', 'date_format:Y-m'],
            'user_id' => ['sometimes', 'integer', Rule::exists(User::class, 'id')],
        ];
    }

    public function period(): Carbon
    {
        return $this->has('period')
            ? Carbon::createFromFormat('!Y-m', $this->input('period'))
            : now()->startOfMonth();
    }

    /**
     * Null means every seller.
     */
    public function userId(): ?int
    {
        return $this->has('user_id') ? $this->integer('user_id') : null;
    }
}
