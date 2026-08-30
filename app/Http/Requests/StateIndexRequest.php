<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StateIndexRequest extends FormRequest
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
            'filter' => ['required', 'array'],
            'filter.country_id' => [
                'required',
                'integer',
                Rule::exists('countries', 'id')->whereNull('deleted_at'),
            ],
        ];
    }

    public function countryId(): int
    {
        return (int) $this->input('filter.country_id');
    }
}
