<?php

namespace App\Enums;

use App\Models\Contact;
use App\Models\Event;
use App\Models\Invoice;
use App\Models\Opportunity;
use App\Models\Payment;
use App\Models\Quote;

enum EmailDocumentType: string
{
    case Contact = 'contact';
    case Event = 'event';
    case Opportunity = 'opportunity';
    case Quote = 'quote';
    case Invoice = 'invoice';
    case Payment = 'payment';

    /**
     * @return list<string>
     */
    public static function aliases(): array
    {
        return array_column(self::cases(), 'value');
    }

    /**
     * @return array<string, class-string>
     */
    public static function morphMap(): array
    {
        $map = [];

        foreach (self::cases() as $case) {
            $map[$case->value] = $case->modelClass();
        }

        return $map;
    }

    /**
     * @return class-string
     */
    public function modelClass(): string
    {
        return match ($this) {
            self::Contact => Contact::class,
            self::Event => Event::class,
            self::Opportunity => Opportunity::class,
            self::Quote => Quote::class,
            self::Invoice => Invoice::class,
            self::Payment => Payment::class,
        };
    }

    public function subjectLabel(): ?string
    {
        return match ($this) {
            self::Quote => __('Quote'),
            self::Invoice => __('Invoice'),
            self::Payment => __('Payment'),
            default => null,
        };
    }
}
