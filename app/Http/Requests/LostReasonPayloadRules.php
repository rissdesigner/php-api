<?php

namespace App\Http\Requests;

use App\Models\LostReason;
use Illuminate\Validation\Rule;

trait LostReasonPayloadRules
{
    /**
     * @return array<string, mixed>
     */
    protected function lostReasonFieldRules(bool $creating): array
    {
        $presence = $creating ? 'required' : 'sometimes';

        return [
            'slug' => array_merge(
                $creating ? ['required'] : ['sometimes'],
                ['string', 'max:50', Rule::unique('lost_reasons', 'slug')->ignore($this->routeLostReason())]
            ),
            'name' => [$presence, 'string', 'max:150'],
            'name_spanish' => ['sometimes', 'nullable', 'string', 'max:150'],
        ];
    }

    protected function routeLostReason(): ?LostReason
    {
        $lostReason = $this->route('lostReason');

        return $lostReason instanceof LostReason ? $lostReason : null;
    }
}
