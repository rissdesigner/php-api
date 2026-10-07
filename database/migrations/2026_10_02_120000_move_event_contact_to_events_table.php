<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('events', function (Blueprint $table) {
            $table->foreignId('contact_id')->nullable()->after('id')->constrained()->restrictOnDelete();
        });

        $this->backfill();

        Schema::table('events', function (Blueprint $table) {
            $table->foreignId('contact_id')->nullable(false)->change();
            $table->index(['contact_id', 'start_at']);
        });

        Schema::dropIfExists('contact_event');
    }

    public function down(): void
    {
        Schema::create('contact_event', function (Blueprint $table) {
            $table->id();
            $table->foreignId('event_id')->constrained()->cascadeOnDelete();
            $table->foreignId('contact_id')->constrained()->cascadeOnDelete();
            $table->boolean('confirmed')->default(false);
            $table->boolean('attended')->default(false);
            $table->softDeletes();
            $table->unique(['event_id', 'contact_id']);
        });

        DB::table('events')->orderBy('id')->each(function (object $event): void {
            DB::table('contact_event')->insert(['event_id' => $event->id, 'contact_id' => $event->contact_id]);
        });

        Schema::table('events', function (Blueprint $table) {
            $table->dropIndex(['contact_id', 'start_at']);
            $table->dropConstrainedForeignId('contact_id');
        });
    }

    /**
     * Events shared by several contacts are copied once per extra contact so no history is lost.
     * An event whose contacts were all removed keeps the last one and is soft-deleted; an event
     * that never had a contact cannot satisfy the required column and is removed.
     */
    private function backfill(): void
    {
        $pivots = DB::table('contact_event')->orderBy('id')->get()->groupBy('event_id');

        foreach (DB::table('events')->orderBy('id')->get() as $event) {
            $rows = $pivots->get($event->id, collect());
            $active = $rows->whereNull('deleted_at')->pluck('contact_id')->values()->all();

            if ($active === [] && $rows->isEmpty()) {
                DB::table('events')->where('id', $event->id)->delete();

                continue;
            }

            if ($active === []) {
                DB::table('events')->where('id', $event->id)->update([
                    'contact_id' => $rows->last()->contact_id,
                    'deleted_at' => $event->deleted_at ?? now(),
                    'deleted_reason' => $event->deleted_reason ?? 'Missing contact',
                ]);

                continue;
            }

            DB::table('events')->where('id', $event->id)->update(['contact_id' => array_shift($active)]);

            foreach ($active as $contactId) {
                DB::table('events')->insert([
                    ...collect((array) $event)->except(['id', 'contact_id'])->all(),
                    'contact_id' => $contactId,
                ]);
            }
        }
    }
};
