<?php

use Carbon\CarbonImmutable;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        $this->moveTextMinutesToNotes();

        DB::statement('ALTER TABLE events ALTER COLUMN minutes TYPE integer USING NULL');

        DB::table('events')->whereNotNull('end_at')->orderBy('id')->each(function (object $event): void {
            $minutes = (int) CarbonImmutable::parse($event->start_at)->diffInMinutes($event->end_at);

            DB::table('events')->where('id', $event->id)->update(['minutes' => max($minutes, 0)]);
        });
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE events ALTER COLUMN minutes TYPE text USING minutes::text');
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
