<?php

namespace App\Http\Requests;

use App\Enums\Language;
use App\Models\User;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class UserConfigRequest extends FormRequest
{
    /**
     * @var list<string>
     */
    public const ALLOWED = ['light_mode', 'language', 'email_signature'];

    public function authorize(): bool
    {
        $user = $this->route('user');

        if (! $user instanceof User) {
            return false;
        }

        return $this->user()?->id === $user->id
            || (bool) $this->user()?->hasPermission('POST_USER_ID_CONFIG');
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'light_mode' => ['sometimes', 'boolean'],
            'language' => ['sometimes', Rule::enum(Language::class)],
            'email_signature' => ['sometimes', 'nullable', 'string', 'max:20000'],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            $keys = array_keys($this->all());

            if ($keys === []) {
                $validator->errors()->add(
                    'config',
                    __('At least one configuration attribute is required.')
                );

                return;
            }

            foreach (array_diff($keys, self::ALLOWED) as $key) {
                $validator->errors()->add(
                    $key,
                    __('validation.in', ['attribute' => $key])
                );
            }
        });
    }
}
