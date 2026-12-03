<?php

namespace App\Services;

use App\Models\User;

class EmailSignature
{
    public function append(string $body, User $actor): string
    {
        $signature = trim((string) $actor->email_signature);

        if ($signature === '') {
            return $body;
        }

        $separator = $body === '' ? '<p><br></p>' : $body.'<p><br></p>';

        return $separator.$signature;
    }
}
