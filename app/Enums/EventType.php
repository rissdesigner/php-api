<?php

namespace App\Enums;

enum EventType: string
{
    case Meeting = 'meeting';
    case Call = 'call';
    case Task = 'task';
    case Other = 'other';
}
