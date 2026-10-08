<?php

namespace App\Http\Requests;

use App\Models\SalesGoal;
use App\Models\User;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;

class SalesGoalSummaryRequest extends FormRequest
{
    /**
     * Without the view-all permission a seller can only see their own summary.
     */
    public function authorize(): bool
    {
        $userId = $this->input('user_id');

        return $userId === null
            || (int) $userId === $this->user()->id
            || $this->user()->hasPermission(SalesGoal::VIEW_ALL_PERMISSION);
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
        if ($this->has('user_id')) {
            return $this->integer('user_id');
        }

        return $this->user()->hasPermission(SalesGoal::VIEW_ALL_PERMISSION) ? null : $this->user()->id;
    }
}
