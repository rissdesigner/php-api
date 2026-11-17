<?php

namespace App\Http\Requests;

use App\Models\ContactOrigin;
use Illuminate\Validation\Rule;

trait ContactOriginPayloadRules
{
    /**
     * @return array<string, mixed>
     */
    protected function contactOriginFieldRules(bool $creating): array
    {
        $presence = $creating ? 'required' : 'sometimes';

        return [
            'code' => array_merge(
                $creating ? ['required'] : ['sometimes'],
                ['string', 'max:50', Rule::unique('contact_origins', 'code')->ignore($this->routeContactOrigin())]
            ),
            'name' => [$presence, 'string', 'max:100'],
            'name_spanish' => [$presence, 'string', 'max:100'],
        ];
    }

    protected function routeContactOrigin(): ?ContactOrigin
    {
        $contactOrigin = $this->route('contactOrigin');

        return $contactOrigin instanceof ContactOrigin ? $contactOrigin : null;
    }
}
