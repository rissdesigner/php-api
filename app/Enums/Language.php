<?php

namespace App\Enums;

enum Language: string
{
    case Spanish = 'Spanish';
    case English = 'English';

    public function locale(): string
    {
        return match ($this) {
            self::English => 'en',
            self::Spanish => 'es',
        };
    }
}
