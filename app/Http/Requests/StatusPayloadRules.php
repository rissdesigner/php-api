<?php

namespace App\Http\Requests;

use App\Enums\StatusLifecycle;
use App\Enums\StatusType;
use App\Models\Status;
use Illuminate\Validation\Rule;

trait StatusPayloadRules
{
    /**
     * @return array<string, mixed>
     */
    protected function statusFieldRules(bool $creating): array
    {
        $presence = $creating ? 'required' : 'sometimes';
        $status = $this->routeStatus();

        return [
            'code' => [$presence, 'string', 'max:255', Rule::unique('statuses', 'code')->ignore($status)],
            'name' => [$presence, 'string', 'max:255'],
            'name_spanish' => [$presence, 'string', 'max:255'],
            'order' => [$presence, 'integer', 'min:1'],
            'priority' => [$presence, 'integer', 'min:1'],
            'color' => [
                $presence,
                'string',
                'regex:/^#[0-9A-Fa-f]{6}$/',
                Rule::unique('statuses', 'color')
                    ->where(fn ($query) => $query->where(
                        'type',
                        $creating ? $this->input('type') : ($status?->type?->value ?? $this->input('type'))
                    ))
                    ->ignore($status),
            ],
            'type' => [$presence, Rule::enum(StatusType::class)],
            'status' => [$presence, Rule::enum(StatusLifecycle::class)],
        ];
    }

    protected function routeStatus(): ?Status
    {
        $status = $this->route('status');

        return $status instanceof Status ? $status : null;
    }
}
