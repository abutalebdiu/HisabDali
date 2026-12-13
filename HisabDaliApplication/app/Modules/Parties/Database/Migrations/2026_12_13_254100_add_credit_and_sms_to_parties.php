<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * M10.06 Credit limit and dues age, M10.05 SMS statement (SRS R1 Part 7
 * §7.1, §7.2): new columns on parties.
 *
 * The SRS names the limit "credit_limit" (money). Money is kept in paisa
 * everywhere in HisabDali, so the column is credit_limit_paisa: NULL = no
 * limit, 0 = no credit at all.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('parties', function (Blueprint $table) {
            $table->bigInteger('credit_limit_paisa')->nullable()->after('opening_note');
            // Days to pay, 0 to 365; NULL = not set (BR-M10.06-03 "late").
            $table->smallInteger('credit_days')->nullable()->after('credit_limit_paisa');
            // SMS after each posted sale, collection or sale return (BR-M10.05-05). Only works with a mobile.
            $table->boolean('sms_statement')->default(true)->after('credit_days');
            // No SMS of any kind (§7.1 sms_opt_out).
            $table->boolean('sms_opt_out')->default(false)->after('sms_statement');
        });

        // "true when the party has a mobile": parties without one start with it off.
        DB::table('parties')->whereNull('mobile')->update(['sms_statement' => false]);

        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE parties ADD CONSTRAINT parties_credit_limit_check CHECK (credit_limit_paisa IS NULL OR credit_limit_paisa BETWEEN 0 AND 99999999999999)');
            DB::statement('ALTER TABLE parties ADD CONSTRAINT parties_credit_days_check CHECK (credit_days IS NULL OR credit_days BETWEEN 0 AND 365)');
        }
    }

    public function down(): void
    {
        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE parties DROP CONSTRAINT IF EXISTS parties_credit_limit_check');
            DB::statement('ALTER TABLE parties DROP CONSTRAINT IF EXISTS parties_credit_days_check');
        }

        Schema::table('parties', function (Blueprint $table) {
            $table->dropColumn(['credit_limit_paisa', 'credit_days', 'sms_statement', 'sms_opt_out']);
        });
    }
};
