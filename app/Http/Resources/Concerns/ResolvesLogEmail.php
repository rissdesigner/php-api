<?php

namespace App\Http\Resources\Concerns;

trait ResolvesLogEmail
{
    /**
     * @return array{id: int, subject: string, to: string, bcc: ?string, status: ?string}|null
     */
    protected function logEmail(): ?array
    {
        if ($this->email_id === null || $this->email === null) {
            return null;
        }

        return [
            'id' => $this->email->id,
            'subject' => $this->email->subject,
            'to' => $this->email->to,
            'bcc' => $this->email->bcc,
            'status' => $this->email->status?->value,
        ];
    }
}
