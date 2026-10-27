<?php

namespace App\Http\Requests;

class DashboardTopCustomersRequest extends DashboardRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            ...parent::rules(),
            'limit' => ['nullable', 'integer', 'min:1', 'max:50'],
        ];
    }

    public function limit(): int
    {
        return $this->integer('limit', 20);
    }
}
