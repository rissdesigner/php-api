<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class StateCatalogIndexRequest extends FormRequest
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
            'filter.slug' => ['sometimes', 'string', 'max:10'],
            'filter.name' => ['sometimes', 'string', 'max:255'],
            'filter.country_id' => ['sometimes', 'integer', 'min:1'],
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
