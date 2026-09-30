<?php

namespace App\Enums;

enum TagType: string
{
    case Contact = 'contact';
    case Opportunity = 'opportunity';
    case Product = 'product';
}
