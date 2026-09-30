<?php

namespace App\Services;

use App\Enums\LogReaction;
use App\Models\User;
use App\Models\UserLog;
use App\Models\UserLogAttachment;
use App\Models\UserLogReaction;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class UserLogService
{
    /**
     * @param  array<string, mixed>  $data
     */
    public function store(User $user, array $data, User $actor): UserLog
    {
        return DB::transaction(function () use ($user, $data, $actor): UserLog {
            return UserLog::query()->create([
                'user_id' => $user->id,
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

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(UserLog $log, array $data, User $actor): UserLog
    {
        return DB::transaction(function () use ($log, $data, $actor): UserLog {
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

    public function destroy(UserLog $log, User $actor): void
    {
        DB::transaction(function () use ($log, $actor): void {
            $log->update(['updated_by' => $actor->id]);
            $log->attachments()->each(function (UserLogAttachment $attachment): void {
                $this->deleteStoredAttachment($attachment);
                $attachment->delete();
            });
            $log->delete();
        });
    }

    public function storeAttachment(UserLog $log, UploadedFile $file): UserLogAttachment
    {
        $extension = $file->guessExtension() ?: $file->extension();
        $filename = sprintf(
            '%s_%s.%s',
            now()->format('Y-m-d'),
            Str::slug(pathinfo($file->getClientOriginalName(), PATHINFO_FILENAME)) ?: 'file',
            $extension
        );
        $path = sprintf('users/%d/logs/%d/%s', $log->user_id, $log->id, $filename);

        Storage::disk('public')->putFileAs(dirname($path), $file, basename($path));

        return UserLogAttachment::query()->create([
            'user_log_id' => $log->id,
            'path' => $path,
            'original_name' => $file->getClientOriginalName(),
        ]);
    }

    public function destroyAttachment(UserLogAttachment $attachment): void
    {
        $this->deleteStoredAttachment($attachment);
        $attachment->delete();
    }

    public function upsertReaction(UserLog $log, User $actor, LogReaction $reaction): UserLogReaction
    {
        return UserLogReaction::query()->updateOrCreate(
            [
                'user_log_id' => $log->id,
                'user_id' => $actor->id,
            ],
            ['reaction' => $reaction]
        );
    }

    public function removeReaction(UserLog $log, User $actor): void
    {
        UserLogReaction::query()
            ->where('user_log_id', $log->id)
            ->where('user_id', $actor->id)
            ->delete();
    }

    private function deleteStoredAttachment(UserLogAttachment $attachment): void
    {
        if ($attachment->path !== null) {
            Storage::disk('public')->delete($attachment->path);
        }
    }
}
