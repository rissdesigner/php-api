<?php

namespace App\Http\Requests;

use App\Enums\LogPriority;
use App\Enums\LogVisibility;
use Illuminate\Validation\Rule;

trait ContactLogPayloadRules
{
    /**
     * @return array<string, mixed>
     */
    protected function contactLogFieldRules(bool $creating): array
    {
        $presence = $creating ? 'required' : 'sometimes';

        return [
            'parent_id' => ['sometimes', 'nullable', 'integer', 'min:1'],
            'name' => [$presence, 'string', 'max:300'],
            'type' => [$presence, Rule::enum(LogVisibility::class)],
            'priority' => [$presence, Rule::enum(LogPriority::class)],
            'score' => ['sometimes', 'nullable', 'integer', 'min:1', 'max:5'],
            'description' => ['sometimes', 'nullable', 'string'],
            'comment' => ['sometimes', 'nullable', 'string'],
        ];
    }
}
