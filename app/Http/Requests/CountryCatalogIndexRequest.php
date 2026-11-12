<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class CountryCatalogIndexRequest extends FormRequest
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
            'filter.slug' => ['sometimes', 'string', 'max:2'],
            'filter.name' => ['sometimes', 'string', 'max:255'],
            'filter.calling_code' => ['sometimes', 'string', 'max:5'],
            'filter.currency_id' => ['sometimes', 'integer', 'min:1'],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function filters(): array
    {
        return collect($this->input('filter', []))
            ->reject(fn (mixed $value): bool => $value === null || $value === '')
            ->all();
    }
}
