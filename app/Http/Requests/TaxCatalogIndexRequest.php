<?php

namespace App\Http\Requests;

use App\Enums\TaxType;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class TaxCatalogIndexRequest extends FormRequest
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
            'filter.slug' => ['sometimes', 'string', 'max:100'],
            'filter.name' => ['sometimes', 'string', 'max:100'],
            'filter.name_spanish' => ['sometimes', 'string', 'max:100'],
            'filter.description' => ['sometimes', 'string', 'max:255'],
            'filter.type' => ['sometimes', Rule::enum(TaxType::class)],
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
