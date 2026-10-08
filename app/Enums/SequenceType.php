<?php

namespace App\Enums;

enum SequenceType: string
{
    case Sale = 'sale';
    case Opportunity = 'opportunity';
    case Quote = 'quote';
    case Invoice = 'invoice';
    case Payment = 'payment';
    case Contact = 'contact';
    case Event = 'event';
    case SalesGoal = 'sales_goal';
    case SalesGoalPayment = 'sales_goal_payment';

    public function prefix(): string
    {
        return match ($this) {
            self::Sale => 'SE',
            self::Opportunity => 'OP',
            self::Quote => 'QT',
            self::Invoice => 'INV',
            self::Payment => 'PY',
            self::Contact => 'CT',
            self::Event => 'EV',
            self::SalesGoal => 'SG',
            self::SalesGoalPayment => 'SGP',
        };
    }
}
