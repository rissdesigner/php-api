<?php

namespace App\Enums;

enum AiInsightType: string
{
    case Summary = 'summary';
    case Opportunities = 'opportunities';
    case Events = 'events';
}
