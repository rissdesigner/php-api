<?php

namespace App\Enums;

enum EventOutcome: string
{
    case Answered = 'answered';
    case NoAnswer = 'no_answer';
    case Voicemail = 'voicemail';
    case Interested = 'interested';
    case NotInterested = 'not_interested';
    case Reschedule = 'reschedule';
}
