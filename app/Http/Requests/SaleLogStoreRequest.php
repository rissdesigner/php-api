<?php

namespace App\Http\Requests;

use App\Models\Sale;
use App\Models\SaleLog;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class SaleLogStoreRequest extends FormRequest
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
        return $this->saleLogFieldRules(creating: true);
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            $this->validateParent($validator);
        });
    }

    private function validateParent(Validator $validator): void
    {
        $parentId = $this->input('parent_id');

        if ($parentId === null || $parentId === '') {
            return;
        }

        /** @var Sale $sale */
        $sale = $this->route('sale');
        $parent = SaleLog::query()->find($parentId);

        if ($parent === null || $parent->sale_id !== $sale->id) {
            $validator->errors()->add('parent_id', __('The selected parent is invalid.'));
        }
    }
}
