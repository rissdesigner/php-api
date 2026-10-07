<?php

use Carbon\CarbonImmutable;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $this->moveTextMinutesToNotes();

        Schema::table('events', function (Blueprint $table) {
            $table->dropColumn('minutes');
        });

        Schema::table('events', function (Blueprint $table) {
            $table->unsignedInteger('minutes')->nullable()->after('end_at');
        });

        DB::table('events')->whereNotNull('end_at')->orderBy('id')->each(function (object $event): void {
            $minutes = (int) CarbonImmutable::parse($event->start_at)->diffInMinutes($event->end_at);

            DB::table('events')->where('id', $event->id)->update(['minutes' => max($minutes, 0)]);
        });
    }

    public function down(): void
    {
        Schema::table('events', function (Blueprint $table) {
            $table->dropColumn('minutes');
        });

        Schema::table('events', function (Blueprint $table) {
            $table->text('minutes')->nullable()->after('completed_at');
        });
    }

    /**
     * The column used to hold free text; it is kept in notes so it is not lost.
     */
    private function moveTextMinutesToNotes(): void
    {
        DB::table('events')->whereNotNull('minutes')->where('minutes', '!=', '')->orderBy('id')
            ->each(function (object $event): void {
                $notes = trim(implode("\n\n", array_filter([$event->notes, $event->minutes])));

                DB::table('events')->where('id', $event->id)->update(['notes' => $notes]);
            });
    }
};
