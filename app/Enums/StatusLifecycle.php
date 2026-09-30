<?php

namespace App\Enums;

enum StatusLifecycle: string
{
    case Active = 'active';
    case Completed = 'completed';
    case Cancel = 'cancel';
    case Close = 'close';
}
