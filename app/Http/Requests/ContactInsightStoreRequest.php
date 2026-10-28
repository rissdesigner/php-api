<?php

namespace App\Http\Requests;

use App\Enums\AiInsightType;
use App\Models\Event;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ContactInsightStoreRequest extends FormRequest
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
            'event_id' => [
                'nullable',
                'integer',
                Rule::prohibitedIf($this->route('type') !== AiInsightType::Events),
                Rule::exists(Event::class, 'id')
                    ->where('contact_id', $this->route('contact')->id)
                    ->whereNull('deleted_at'),
            ],
        ];
    }

    public function baseEvent(): ?Event
    {
        $id = $this->validated('event_id');

        return $id === null ? null : Event::query()->find($id);
    }
}
