<?php

namespace App\Http\Requests;

class DashboardAlertsRequest extends DashboardAsOfRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            ...parent::rules(),
            'expiring_days' => ['nullable', 'integer', 'min:1', 'max:30'],
        ];
    }

    public function expiringDays(): int
    {
        return $this->integer('expiring_days', 7);
    }
}
