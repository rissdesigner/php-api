<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class LostReasonCatalogIndexRequest extends FormRequest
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
            'filter.slug' => ['sometimes', 'string', 'max:50'],
            'filter.name' => ['sometimes', 'string', 'max:150'],
            'filter.name_spanish' => ['sometimes', 'string', 'max:150'],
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
