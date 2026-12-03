<?php

namespace App\Services;

use App\Enums\LogPriority;
use App\Enums\LogReaction;
use App\Enums\LogVisibility;
use App\Models\Sale;
use App\Models\SaleLog;
use App\Models\SaleLogAttachment;
use App\Models\SaleLogReaction;
use App\Models\Status;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class SaleLogService
{
    /**
     * @param  array<string, mixed>  $data
     */
    public function store(Sale $sale, array $data, User $actor): SaleLog
    {
        return DB::transaction(function () use ($sale, $data, $actor): SaleLog {
            return SaleLog::query()->create([
                'sale_id' => $sale->id,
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

    public function record(int $saleId, string $name, User $actor, ?string $description = null, ?int $emailId = null): SaleLog
    {
        return SaleLog::query()->create([
            'sale_id' => $saleId,
            'name' => $name,
            'description' => $description,
            'email_id' => $emailId,
            'type' => LogVisibility::Public,
            'priority' => LogPriority::Medium,
            'created_by' => $actor->id,
            'updated_by' => $actor->id,
        ]);
    }

    public function recordStatusChange(int $saleId, ?Status $previous, Status $next, User $actor): SaleLog
    {
        $oldName = $previous?->localizedName($actor->language) ?? '-';

        return $this->record($saleId, "{$oldName} => {$next->localizedName($actor->language)}", $actor);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(SaleLog $log, array $data, User $actor): SaleLog
    {
        return DB::transaction(function () use ($log, $data, $actor): SaleLog {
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

    public function destroy(SaleLog $log, User $actor): void
    {
        DB::transaction(function () use ($log, $actor): void {
            $log->update(['updated_by' => $actor->id]);
            $log->attachments()->each(function (SaleLogAttachment $attachment): void {
                $this->deleteStoredAttachment($attachment);
                $attachment->delete();
            });
            $log->delete();
        });
    }

    public function storeAttachment(SaleLog $log, UploadedFile $file): SaleLogAttachment
    {
        $extension = $file->guessExtension() ?: $file->extension();
        $filename = sprintf(
            '%s_%s.%s',
            now()->format('Y-m-d'),
            Str::slug(pathinfo($file->getClientOriginalName(), PATHINFO_FILENAME)) ?: 'file',
            $extension
        );
        $path = sprintf('sales/%d/logs/%d/%s', $log->sale_id, $log->id, $filename);

        Storage::disk('public')->putFileAs(dirname($path), $file, basename($path));

        return SaleLogAttachment::query()->create([
            'sale_log_id' => $log->id,
            'path' => $path,
            'original_name' => $file->getClientOriginalName(),
        ]);
    }

    public function destroyAttachment(SaleLogAttachment $attachment): void
    {
        $this->deleteStoredAttachment($attachment);
        $attachment->delete();
    }

    public function upsertReaction(SaleLog $log, User $actor, LogReaction $reaction): SaleLogReaction
    {
        return SaleLogReaction::query()->updateOrCreate(
            [
                'sale_log_id' => $log->id,
                'user_id' => $actor->id,
            ],
            ['reaction' => $reaction]
        );
    }

    public function removeReaction(SaleLog $log, User $actor): void
    {
        SaleLogReaction::query()
            ->where('sale_log_id', $log->id)
            ->where('user_id', $actor->id)
            ->delete();
    }

    private function deleteStoredAttachment(SaleLogAttachment $attachment): void
    {
        if ($attachment->path !== null) {
            Storage::disk('public')->delete($attachment->path);
        }
    }
}
