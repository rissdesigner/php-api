<?php

namespace App\Http\Requests;

use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;

/**
 * Widgets "as of today" do not depend on the dashboard period: they get the frontend's today instead.
 */
class DashboardAsOfRequest extends DashboardRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'as_of' => ['required', 'date_format:Y-m-d'],
            'user_id' => ['nullable', 'integer', Rule::exists(User::class, 'id')],
        ];
    }

    public function asOf(): Carbon
    {
        return Carbon::createFromFormat('Y-m-d', $this->validated('as_of'))->startOfDay();
    }
}
