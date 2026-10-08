<?php

namespace App\Enums;

enum EventTimeLogEndReason: string
{
    case Paused = 'paused';
    case Switched = 'switched';
    case Completed = 'completed';
    case Logout = 'logout';
    case Stale = 'stale';
}
