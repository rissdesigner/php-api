<?php

namespace App\Enums;

enum EventDirection: string
{
    case Inbound = 'inbound';
    case Outbound = 'outbound';
}
