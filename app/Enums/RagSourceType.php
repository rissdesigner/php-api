<?php

namespace App\Enums;

use App\Models\ContactLog;
use App\Models\ContactLogAttachment;
use App\Models\Event;
use Illuminate\Database\Eloquent\Model;

enum RagSourceType: string
{
    case ContactLog = 'contact_log';
    case Event = 'event';
    case Attachment = 'attachment';

    public static function fromModel(Model $model): self
    {
        return match (true) {
            $model instanceof ContactLog => self::ContactLog,
            $model instanceof Event => self::Event,
            $model instanceof ContactLogAttachment => self::Attachment,
        };
    }

    /**
     * Columns that end up in the indexed text. Visibility and owner are not here: search checks them live.
     *
     * @return list<string>
     */
    public function indexedFields(): array
    {
        return match ($this) {
            self::ContactLog => ['contact_id', 'name', 'description', 'comment'],
            self::Event => ['contact_id', 'name', 'event_type_id', 'direction', 'outcome', 'description', 'notes', 'start_at'],
            self::Attachment => ['contact_log_id', 'path', 'original_name'],
        };
    }
}
