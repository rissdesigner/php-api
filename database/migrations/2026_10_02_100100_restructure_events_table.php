<?php

use Carbon\CarbonImmutable;
use Database\Seeders\StatusSeeder;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const STATUS_CODES = [
        'pending' => 'EV_PENDING',
        'rescheduled' => 'EV_RESCHEDULED',
        'completed' => 'EV_COMPLETED',
        'done' => 'EV_COMPLETED',
        'cancelled' => 'EV_CANCELLED',
    ];

    public function up(): void
    {
        (new StatusSeeder)->run();

        Schema::table('events', function (Blueprint $table) {
            $table->foreign('event_type_id')->references('id')->on('event_types')->restrictOnDelete();
            $table->foreign('status_id')->references('id')->on('statuses')->restrictOnDelete();
            $table->foreign('sale_id')->references('id')->on('sales')->nullOnDelete();
            $table->foreign('opportunity_id')->references('id')->on('opportunities')->nullOnDelete();
        });

        $this->backfill();

        Schema::table('events', function (Blueprint $table) {
            $table->dropIndex(['status']);
            $table->dropColumn(['type', 'status']);
        });

        Schema::table('events', function (Blueprint $table) {
            $table->unsignedBigInteger('event_type_id')->nullable(false)->change();
            $table->unsignedBigInteger('status_id')->nullable(false)->change();
        });
    }

    public function down(): void
    {
        Schema::table('events', function (Blueprint $table) {
            $table->string('type')->nullable()->after('name');
            $table->string('status')->default('pending')->index()->after('end_at');
        });

        $types = DB::table('event_types')->pluck('code', 'id');
        $statuses = DB::table('statuses')->where('type', 'event')->pluck('code', 'id');
        $legacy = array_flip(array_diff_key(self::STATUS_CODES, ['done' => true]));

        DB::table('events')->orderBy('id')->each(function (object $event) use ($types, $statuses, $legacy): void {
            DB::table('events')->where('id', $event->id)->update([
                'type' => $types[$event->event_type_id] ?? 'other',
                'status' => $legacy[$statuses[$event->status_id] ?? ''] ?? 'pending',
            ]);
        });

        Schema::table('events', function (Blueprint $table) {
            $table->string('type')->nullable(false)->change();
            $table->dropForeign(['opportunity_id']);
            $table->dropForeign(['sale_id']);
            $table->dropForeign(['status_id']);
            $table->dropForeign(['event_type_id']);
        });

        Schema::table('events', function (Blueprint $table) {
            $table->unsignedBigInteger('event_type_id')->nullable()->change();
            $table->unsignedBigInteger('status_id')->nullable()->change();
        });

        DB::table('statuses')->where('type', 'event')->delete();
    }

    private function backfill(): void
    {
        $types = DB::table('event_types')->pluck('id', 'code');
        $statuses = DB::table('statuses')->where('type', 'event')->pluck('id', 'code');

        DB::table('events')->orderBy('id')->each(function (object $event) use ($types, $statuses): void {
            $code = self::STATUS_CODES[strtolower((string) $event->status)] ?? 'EV_PENDING';
            $duration = null;

            if ($event->end_at !== null) {
                $minutes = (int) CarbonImmutable::parse($event->start_at)->diffInMinutes($event->end_at);
                $duration = $minutes > 0 ? min($minutes, 32767) : null;
            }

            DB::table('events')->where('id', $event->id)->update([
                'event_type_id' => $types[$event->type] ?? $types['other'],
                'status_id' => $statuses[$code],
                'duration_seconds' => $duration !== null ? $duration * 60 : null,
                'completed_at' => $code === 'EV_COMPLETED' ? ($event->end_at ?? $event->start_at) : null,
            ]);
        });
    }
};
