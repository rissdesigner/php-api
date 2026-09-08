<?php

namespace App\Http\Requests;

use App\Enums\LogReaction;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ContactLogReactionIndexRequest extends FormRequest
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
            'reaction' => ['sometimes', Rule::enum(LogReaction::class)],
        ];
    }

    public function reactionFilter(): ?LogReaction
    {
        return $this->enum('reaction', LogReaction::class);
    }
}
