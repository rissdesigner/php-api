<?php

namespace App\Http\Requests;

trait NormalizesTagNames
{
    protected function prepareForValidation(): void
    {
        if (! $this->exists('tags') || ! is_array($this->input('tags'))) {
            return;
        }

        $normalized = [];
        $seen = [];

        foreach ($this->input('tags') as $tag) {
            if (! is_string($tag)) {
                $normalized[] = $tag;

                continue;
            }

            $trimmed = trim($tag);
            $key = mb_strtolower($trimmed);

            if ($key !== '' && isset($seen[$key])) {
                continue;
            }

            if ($key !== '') {
                $seen[$key] = true;
            }

            $normalized[] = $trimmed;
        }

        $this->merge(['tags' => $normalized]);
    }
}
