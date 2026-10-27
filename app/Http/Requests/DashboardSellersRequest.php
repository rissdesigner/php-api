<?php

namespace App\Http\Requests;

class DashboardSellersRequest extends DashboardRequest
{
    public function authorize(): bool
    {
        return $this->user()->isAdmin();
    }
}
