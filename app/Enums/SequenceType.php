<?php

namespace App\Enums;

enum SequenceType: string
{
    case Sale = 'sale';
    case Opportunity = 'opportunity';
    case Quote = 'quote';
    case Invoice = 'invoice';

    public function prefix(): string
    {
        return match ($this) {
            self::Sale => 'SE',
            self::Opportunity => 'OP',
            self::Quote => 'QT',
            self::Invoice => 'INV',
        };
    }
}
