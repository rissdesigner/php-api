<?php

namespace App\Enums;

enum StatusType: string
{
    case Contact = 'contact';
    case Opportunity = 'opportunity';
    case Quote = 'quote';
    case Invoice = 'invoice';
    case Payment = 'payment';
    case Event = 'event';
}
