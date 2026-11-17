<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class ContactOriginCatalogIndexRequest extends FormRequest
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
            'filter.code' => ['sometimes', 'string', 'max:50'],
            'filter.name' => ['sometimes', 'string', 'max:100'],
            'filter.name_spanish' => ['sometimes', 'string', 'max:100'],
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
