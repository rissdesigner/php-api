<?php

namespace App\Http\Requests;

use App\Enums\StatusLifecycle;
use App\Enums\StatusType;
use App\Models\Status;
use Closure;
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
            'type' => [$presence, Rule::enum(StatusType::class), $this->freezeOnlyForDocuments($status)],
            'status' => [$presence, Rule::enum(StatusLifecycle::class), $this->freezeOnlyForDocuments($status)],
        ];
    }

    private function freezeOnlyForDocuments(?Status $status): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail) use ($status): void {
            $type = $this->input('type', $status?->type?->value);
            $lifecycle = $this->input('status', $status?->status?->value);

            if ($lifecycle === StatusLifecycle::Freeze->value
                && ! in_array($type, [StatusType::Quote->value, StatusType::Invoice->value], true)) {
                $fail(__('The freeze status only applies to quotes and invoices.'));
            }
        };
    }

    protected function routeStatus(): ?Status
    {
        $status = $this->route('status');

        return $status instanceof Status ? $status : null;
    }
}
