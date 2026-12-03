<?php

namespace App\Services;

use App\Enums\LogPriority;
use App\Enums\LogReaction;
use App\Enums\LogVisibility;
use App\Models\Contact;
use App\Models\ContactLog;
use App\Models\ContactLogAttachment;
use App\Models\ContactLogReaction;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class ContactLogService
{
    /**
     * @param  array<string, mixed>  $data
     */
    public function store(Contact $contact, array $data, User $actor): ContactLog
    {
        return DB::transaction(function () use ($contact, $data, $actor): ContactLog {
            return ContactLog::query()->create([
                'contact_id' => $contact->id,
                'parent_id' => $data['parent_id'] ?? null,
                'name' => $data['name'],
                'type' => $data['type'],
                'priority' => $data['priority'],
                'score' => $data['score'] ?? null,
                'description' => $data['description'] ?? null,
                'comment' => $data['comment'] ?? null,
                'created_by' => $actor->id,
                'updated_by' => $actor->id,
            ]);
        });
    }

    public function record(Contact $contact, string $name, User $actor, ?string $description = null, ?int $emailId = null): ContactLog
    {
        return ContactLog::query()->create([
            'contact_id' => $contact->id,
            'name' => $name,
            'description' => $description,
            'email_id' => $emailId,
            'type' => LogVisibility::Public,
            'priority' => LogPriority::Medium,
            'created_by' => $actor->id,
            'updated_by' => $actor->id,
        ]);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(ContactLog $log, array $data, User $actor): ContactLog
    {
        return DB::transaction(function () use ($log, $data, $actor): ContactLog {
            $log->fill([
                'parent_id' => array_key_exists('parent_id', $data) ? $data['parent_id'] : $log->parent_id,
                'name' => $data['name'] ?? $log->name,
                'type' => $data['type'] ?? $log->type,
                'priority' => $data['priority'] ?? $log->priority,
                'score' => array_key_exists('score', $data) ? $data['score'] : $log->score,
                'description' => array_key_exists('description', $data) ? $data['description'] : $log->description,
                'comment' => array_key_exists('comment', $data) ? $data['comment'] : $log->comment,
                'updated_by' => $actor->id,
            ]);
            $log->save();

            return $log;
        });
    }

    public function destroy(ContactLog $log, User $actor): void
    {
        DB::transaction(function () use ($log, $actor): void {
            $log->update(['updated_by' => $actor->id]);
            $log->attachments()->each(function (ContactLogAttachment $attachment): void {
                $this->deleteStoredAttachment($attachment);
                $attachment->delete();
            });
            $log->delete();
        });
    }

    public function storeAttachment(ContactLog $log, UploadedFile $file): ContactLogAttachment
    {
        $extension = $file->guessExtension() ?: $file->extension();
        $filename = sprintf(
            '%s_%s.%s',
            now()->format('Y-m-d'),
            Str::slug(pathinfo($file->getClientOriginalName(), PATHINFO_FILENAME)) ?: 'file',
            $extension
        );
        $path = sprintf('contacts/%d/logs/%d/%s', $log->contact_id, $log->id, $filename);

        Storage::disk('public')->putFileAs(dirname($path), $file, basename($path));

        return ContactLogAttachment::query()->create([
            'contact_log_id' => $log->id,
            'path' => $path,
            'original_name' => $file->getClientOriginalName(),
        ]);
    }

    public function destroyAttachment(ContactLogAttachment $attachment): void
    {
        $this->deleteStoredAttachment($attachment);
        $attachment->delete();
    }

    public function upsertReaction(ContactLog $log, User $actor, LogReaction $reaction): ContactLogReaction
    {
        return ContactLogReaction::query()->updateOrCreate(
            [
                'contact_log_id' => $log->id,
                'user_id' => $actor->id,
            ],
            ['reaction' => $reaction]
        );
    }

    public function removeReaction(ContactLog $log, User $actor): void
    {
        ContactLogReaction::query()
            ->where('contact_log_id', $log->id)
            ->where('user_id', $actor->id)
            ->delete();
    }

    private function deleteStoredAttachment(ContactLogAttachment $attachment): void
    {
        if ($attachment->path !== null) {
            Storage::disk('public')->delete($attachment->path);
        }
    }
}
