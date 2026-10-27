<?php

namespace App\Http\Requests;

use App\Models\User;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;

class DashboardRequest extends FormRequest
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
            'date_from' => ['required', 'date_format:Y-m-d'],
            'date_to' => ['required', 'date_format:Y-m-d', 'after_or_equal:date_from'],
            'user_id' => ['nullable', 'integer', Rule::exists(User::class, 'id')],
        ];
    }

    public function dateFrom(): Carbon
    {
        return Carbon::createFromFormat('Y-m-d', $this->validated('date_from'))->startOfDay();
    }

    public function dateTo(): Carbon
    {
        return Carbon::createFromFormat('Y-m-d', $this->validated('date_to'))->endOfDay();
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
