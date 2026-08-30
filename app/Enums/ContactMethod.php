<?php

namespace App\Enums;

enum ContactMethod: string
{
    case Email = 'email';
    case Phone = 'phone';
    case Meet = 'meet';
    case Message = 'message';
    case Chat = 'chat';
}
