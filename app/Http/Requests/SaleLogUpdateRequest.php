<?php

namespace App\Http\Requests;

use App\Models\Sale;
use App\Models\SaleLog;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class SaleLogUpdateRequest extends FormRequest
{
    use SaleLogPayloadRules;

    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return $this->saleLogFieldRules(creating: false);
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            $this->validateParent($validator);
        });
    }

    private function validateParent(Validator $validator): void
    {
        if (! $this->has('parent_id')) {
            return;
        }

        $parentId = $this->input('parent_id');

        if ($parentId === null || $parentId === '') {
            return;
        }

        /** @var Sale $sale */
        $sale = $this->route('sale');

        /** @var SaleLog $log */
        $log = $this->route('log');
        $parent = SaleLog::query()->find($parentId);

        if ($parent === null || $parent->sale_id !== $sale->id || $parent->id === $log->id) {
            $validator->errors()->add('parent_id', __('The selected parent is invalid.'));
        }
    }
}
