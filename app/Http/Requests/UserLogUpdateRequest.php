<?php

namespace App\Http\Requests;

use App\Models\User;
use App\Models\UserLog;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class UserLogUpdateRequest extends FormRequest
{
    use UserLogPayloadRules;

    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return $this->userLogFieldRules(creating: false);
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            $this->validateParent($validator);
        });
    }

    private function validateParent(Validator $validator): void
    {
        if (! $this->has('parent_id')) {
            return;
        }

        $parentId = $this->input('parent_id');

        if ($parentId === null || $parentId === '') {
            return;
        }

        /** @var User $user */
        $user = $this->route('user');

        /** @var UserLog $log */
        $log = $this->route('log');
        $parent = UserLog::query()->find($parentId);

        if ($parent === null || $parent->user_id !== $user->id || $parent->id === $log->id) {
            $validator->errors()->add('parent_id', __('The selected parent is invalid.'));
        }
    }
}
