<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * M25.04 record versions (FR-ID-05, BR-M25.04-01) and the flag columns of
 * M25.03 (BR-M25.03-06). Added by hand. Every addition is guarded, so the
 * migration also runs where a table is not built yet or already has the
 * column (operations, activities, schedules, lots, crop_task_templates,
 * accounts and field_definitions made `version` themselves):
 *
 *  - version integer NOT NULL DEFAULT 1 on the edited tables that sync as
 *    merge_fields and had none: parties, items, unit_conversions,
 *    stock_locations, assets, documents (and attachments when it exists).
 *    The models get App\Modules\Sync\Support\HasSyncVersion (SHARED CHANGES);
 *  - parties.flags jsonb DEFAULT '[]' (possible_duplicate, FR-M25.03-08);
 *  - user_devices.open_conflicts: the phone's count of open conflicts, sent
 *    with each push (FR-M25.04-16).
 */
return new class extends Migration
{
    /** Tables that get a version column. */
    private const VERSIONED = ['parties', 'items', 'unit_conversions', 'stock_locations', 'assets', 'documents', 'attachments'];

    public function up(): void
    {
        foreach (self::VERSIONED as $name) {
            if (Schema::hasTable($name) && ! Schema::hasColumn($name, 'version')) {
                Schema::table($name, function (Blueprint $table) {
                    $table->unsignedInteger('version')->default(1);
                });
            }
        }

        if (Schema::hasTable('parties') && ! Schema::hasColumn('parties', 'flags')) {
            Schema::table('parties', function (Blueprint $table) {
                $table->jsonb('flags')->default('[]');
            });
        }

        if (Schema::hasTable('user_devices') && ! Schema::hasColumn('user_devices', 'open_conflicts')) {
            Schema::table('user_devices', function (Blueprint $table) {
                $table->unsignedInteger('open_conflicts')->default(0);
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('user_devices') && Schema::hasColumn('user_devices', 'open_conflicts')) {
            Schema::table('user_devices', fn (Blueprint $table) => $table->dropColumn('open_conflicts'));
        }

        if (Schema::hasTable('parties') && Schema::hasColumn('parties', 'flags')) {
            Schema::table('parties', fn (Blueprint $table) => $table->dropColumn('flags'));
        }

        // The tables that had no version column before this migration (attachments is left alone: built later).
        foreach (['parties', 'items', 'unit_conversions', 'stock_locations', 'assets', 'documents'] as $name) {
            if (Schema::hasTable($name) && Schema::hasColumn($name, 'version')) {
                Schema::table($name, fn (Blueprint $table) => $table->dropColumn('version'));
            }
        }
    }
};
