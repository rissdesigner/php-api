<?php

namespace App\Http\Requests;

use App\Http\Requests\Concerns\ValidatesReportPeriod;
use App\Models\User;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class DashboardRequest extends FormRequest
{
    use ValidatesReportPeriod;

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
            ...$this->periodRules(),
            'user_id' => ['nullable', 'integer', Rule::exists(User::class, 'id')],
        ];
    }

    /**
     * Seller whose data is returned; null means the whole team. Only admins can choose,
     * everyone else always gets their own data.
     */
    public function userId(): ?int
    {
        $user = $this->user();

        if (! $user->isAdmin()) {
            return $user->id;
        }

        return $this->filled('user_id') ? $this->integer('user_id') : null;
    }
}
