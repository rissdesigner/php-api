<?php

namespace App\Enums;

enum EmailStatus: string
{
    case Pending = 'pending';
    case Sent = 'sent';
    case Failed = 'failed';
    // A failed email that was sent again as a new email; the new one points to it with parent_id.
    case Resend = 'resend';
}
