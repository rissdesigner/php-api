<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class EmailCatalogIndexRequest extends FormRequest
{
    // The catalog answers "how did these emails go?" right after sending them, never the whole history.
    private const MAX_IDS = 50;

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
            'filter.id' => ['required', 'string', 'max:2000', 'regex:/^\s*\d+(\s*,\s*\d+)*\s*$/'],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            if ($validator->errors()->isEmpty() && count($this->ids()) > self::MAX_IDS) {
                $validator->errors()->add('filter.id', __('validation.max.array', [
                    'attribute' => 'filter.id',
                    'max' => self::MAX_IDS,
                ]));
            }
        });
    }

    /**
     * @return list<int>
     */
    public function ids(): array
    {
        $ids = array_map(intval(...), explode(',', (string) $this->input('filter.id', '')));

        return array_values(array_unique(array_filter($ids, fn (int $id): bool => $id > 0)));
    }
}
