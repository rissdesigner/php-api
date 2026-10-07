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

    private const STATUS_TYPES = ['contact', 'opportunity', 'quote', 'invoice', 'payment'];

    public function up(): void
    {
        $this->setMysqlStatusTypes([...self::STATUS_TYPES, 'event']);
        (new StatusSeeder)->run();

        Schema::table('events', function (Blueprint $table) {
            $table->foreignId('event_type_id')->nullable()->after('name')->constrained()->restrictOnDelete();
            $table->foreignId('status_id')->nullable()->after('event_type_id')->constrained('statuses')->restrictOnDelete();
            $table->string('direction', 20)->nullable()->after('status_id');
            $table->string('outcome', 30)->nullable()->after('direction');
            $table->unsignedSmallInteger('duration_minutes')->nullable()->after('start_at');
            $table->dateTime('completed_at')->nullable()->after('end_at');
            $table->foreignId('sale_id')->nullable()->after('location')->constrained()->nullOnDelete();
            $table->foreignId('opportunity_id')->nullable()->after('sale_id')->constrained()->nullOnDelete();
        });

        $this->backfill();

        Schema::table('events', function (Blueprint $table) {
            $table->dropIndex(['status']);
            $table->dropColumn(['type', 'status']);
        });

        Schema::table('events', function (Blueprint $table) {
            $table->foreignId('event_type_id')->nullable(false)->change();
            $table->foreignId('status_id')->nullable(false)->change();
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
            $table->dropConstrainedForeignId('opportunity_id');
            $table->dropConstrainedForeignId('sale_id');
            $table->dropConstrainedForeignId('status_id');
            $table->dropConstrainedForeignId('event_type_id');
            $table->dropColumn(['direction', 'outcome', 'duration_minutes', 'completed_at']);
        });

        DB::table('statuses')->where('type', 'event')->delete();
        $this->setMysqlStatusTypes(self::STATUS_TYPES);
    }

    /**
     * statuses.type is an ENUM on MySQL (see extend_statuses_type_and_color_unique).
     *
     * @param  list<string>  $types
     */
    private function setMysqlStatusTypes(array $types): void
    {
        if (DB::getDriverName() !== 'mysql') {
            return;
        }

        $values = implode(', ', array_map(fn (string $type): string => "'{$type}'", $types));
        DB::statement("ALTER TABLE statuses MODIFY COLUMN type ENUM({$values}) NOT NULL DEFAULT 'contact'");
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
                $duration = $minutes > 0 ? min($minutes, 65535) : null;
            }

            DB::table('events')->where('id', $event->id)->update([
                'event_type_id' => $types[$event->type] ?? $types['other'],
                'status_id' => $statuses[$code],
                'duration_minutes' => $duration,
                'completed_at' => $code === 'EV_COMPLETED' ? ($event->end_at ?? $event->start_at) : null,
            ]);
        });
    }
};
