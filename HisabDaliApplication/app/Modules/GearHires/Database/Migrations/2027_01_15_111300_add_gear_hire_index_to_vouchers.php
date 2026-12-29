<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/** M68.05 The papers of a hire, and those of a booked event (batch 40), are found by the id in their meta on every list and page of them: without an index the vouchers of every business were read through. Added by hand (batch 41). */
return new class extends Migration
{
    private const FOR = ['vouchers_gear_hire' => 'gear_hire_id', 'vouchers_event_booking' => 'event_booking_id'];

    public function up(): void
    {
        foreach (DB::getDriverName() === 'pgsql' ? self::FOR : [] as $name => $key) {
            DB::statement("CREATE INDEX IF NOT EXISTS {$name} ON vouchers ((meta->>'{$key}')) WHERE meta->>'{$key}' IS NOT NULL");
        }
    }

    public function down(): void
    {
        foreach (array_keys(self::FOR) as $name) {
            DB::statement("DROP INDEX IF EXISTS {$name}");
        }
    }
};
