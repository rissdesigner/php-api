<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;

/**
 * Tax as the form pickers read it: a tax without a Spanish name shows its English name instead.
 */
class TaxCatalogResource extends TaxResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            ...parent::toArray($request),
            'name_spanish' => $this->name_spanish ?: $this->name,
        ];
    }
}
