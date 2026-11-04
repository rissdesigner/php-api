<?php

namespace App\Http\Requests;

/**
 * PostgreSQL compares strings case-sensitively, so login and email are stored in lowercase
 * to keep them unique regardless of how they are typed.
 */
trait NormalizesUserIdentifiers
{
    protected function prepareForValidation(): void
    {
        foreach (['login', 'email'] as $field) {
            if (is_string($this->input($field))) {
                $this->merge([$field => mb_strtolower(trim($this->input($field)))]);
            }
        }
    }
}
