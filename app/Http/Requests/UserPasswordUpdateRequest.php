<?php

namespace App\Http\Requests;

use App\Models\User;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\Validator;

class UserPasswordUpdateRequest extends FormRequest
{
    /**
     * @var list<string>
     */
    private const WEAK_PASSWORDS = [
        'password',
        'Password1',
        'Password123',
        '12345678',
        'qwerty',
        'Qwerty123',
        'admin123',
        'letmein',
    ];

    public function authorize(): bool
    {
        $user = $this->routeUser();

        if (! $user instanceof User) {
            return false;
        }

        return $this->user()?->id === $user->id
            || (bool) $this->user()?->hasPermission('PUT_USER_ID_PASSWORD');
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'old_password' => ['required', 'string'],
            'new_password' => ['required', 'string', 'same:confirm_password', $this->passwordRule(), $this->weakPasswordRule()],
            'confirm_password' => ['required', 'string'],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            $user = $this->routeUser();
            $old = $this->input('old_password');

            if (! $user || ! is_string($old) || $old === '') {
                return;
            }

            if (! Hash::check($old, $user->password)) {
                $validator->errors()->add('old_password', __('The current password is incorrect.'));
            }
        });
    }

    private function passwordRule(): Password
    {
        $rule = Password::min(8)->mixedCase()->numbers();

        if (! app()->environment('testing')) {
            $rule->uncompromised();
        }

        return $rule;
    }

    private function weakPasswordRule(): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail): void {
            if (! is_string($value)) {
                return;
            }

            foreach (self::WEAK_PASSWORDS as $weak) {
                if (strcasecmp($value, $weak) === 0) {
                    $fail(__('validation.password.uncompromised'));

                    return;
                }
            }
        };
    }

    private function routeUser(): ?User
    {
        $user = $this->route('user');

        return $user instanceof User ? $user : null;
    }
}
