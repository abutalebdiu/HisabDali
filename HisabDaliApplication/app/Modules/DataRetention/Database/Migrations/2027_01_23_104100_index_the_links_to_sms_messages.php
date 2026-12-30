<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * M26.06 (batch 49) The nightly job deletes old SMS, and the database then empties the link in each of these tables. Without an
 * index it reads the whole table again for every single SMS, and with many SMS each batch would run into its time limit.
 */
return new class extends Migration
{
    private const TABLES = ['order_sms', 'daily_deposits', 'crop_alert_sms', 'salon_reminders', 'laundry_messages', 'travel_messages', 'coop_saving_reminders', 'meeting_messages', 'mess_messages', 'rent_messages', 'tailor_messages', 'repair_messages', 'vet_messages', 'garage_messages'];

    public function up(): void
    {
        foreach (self::TABLES as $table) {
            DB::statement("CREATE INDEX IF NOT EXISTS {$table}_sms_message_id_index ON {$table} (sms_message_id) WHERE sms_message_id IS NOT NULL");
        }
    }

    public function down(): void
    {
        foreach (self::TABLES as $table) {
            DB::statement("DROP INDEX IF EXISTS {$table}_sms_message_id_index");
        }
    }
};
