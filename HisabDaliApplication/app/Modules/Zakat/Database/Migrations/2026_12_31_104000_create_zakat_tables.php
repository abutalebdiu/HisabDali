<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * M13.19 Zakat. Added by hand (batch 26).
 *
 *  - zakat_sheets: one sheet of a year, of a business (business_id) or of a
 *    person (user_id); every figure, choice and price is in data_enc,
 *    encrypted. A finished sheet is never changed: a new version of the same
 *    series_id takes its place.
 *  - zakat_payments: what was given of a series, out of the money of a
 *    business (voucher_id; the sum is read there) or out of the own pocket
 *    (the sum is in data_enc).
 *  - zakat_reminders: the day a person wants to be reminded, for the own
 *    sheet or that of a business.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('zakat_sheets', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('series_id');
            $table->unsignedSmallInteger('version_no')->default(1);
            $table->string('kind', 10);
            $table->foreignUuid('business_id')->nullable()->constrained()->restrictOnDelete();
            $table->foreignUuid('user_id')->nullable()->constrained()->cascadeOnDelete();
            // The day the property is looked at.
            $table->date('on_day');
            $table->string('state', 10)->default('draft');
            $table->text('data_enc')->nullable();
            // Who typed the price of gold or silver last, and when: only that person gets it proposed again.
            $table->foreignUuid('priced_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('priced_at')->nullable();
            $table->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignUuid('finished_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('finished_at')->nullable();
            $table->timestamps();
            $table->unique(['series_id', 'version_no']);
            $table->index(['business_id', 'on_day']);
            $table->index(['user_id', 'on_day']);
        });

        Schema::create('zakat_payments', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('series_id')->index();
            // The button pressed twice writes once.
            $table->uuid('form_key')->unique();
            $table->date('paid_on');
            // The business whose money it was, with its voucher; both empty = the own pocket.
            $table->foreignUuid('business_id')->nullable()->constrained()->restrictOnDelete();
            $table->foreignUuid('voucher_id')->nullable()->unique()->constrained('vouchers')->restrictOnDelete();
            $table->text('data_enc')->nullable();
            $table->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('undone_at')->nullable();
            $table->timestamps();
        });

        Schema::create('zakat_reminders', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('user_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('business_id')->nullable()->constrained()->cascadeOnDelete();
            $table->date('on_day')->index();
            // The on_day that was told already.
            $table->date('told_for')->nullable();
            $table->timestamps();
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement("ALTER TABLE zakat_sheets ADD CONSTRAINT zakat_sheets_whose CHECK ((kind = 'business' AND business_id IS NOT NULL AND user_id IS NULL) OR (kind = 'personal' AND user_id IS NOT NULL AND business_id IS NULL))");
            DB::statement("ALTER TABLE zakat_sheets ADD CONSTRAINT zakat_sheets_state CHECK (state IN ('draft', 'final', 'replaced'))");
            DB::statement('ALTER TABLE zakat_payments ADD CONSTRAINT zakat_payments_voucher CHECK ((voucher_id IS NULL) = (business_id IS NULL))');
            // One sheet at a time is being worked on, and one of a series counts.
            DB::statement("CREATE UNIQUE INDEX zakat_sheets_one_draft ON zakat_sheets (business_id, user_id) NULLS NOT DISTINCT WHERE state = 'draft'");
            DB::statement("CREATE UNIQUE INDEX zakat_sheets_one_final ON zakat_sheets (series_id) WHERE state = 'final'");
            DB::statement('CREATE UNIQUE INDEX zakat_reminders_one ON zakat_reminders (user_id, business_id) NULLS NOT DISTINCT');
        } else {
            Schema::table('zakat_reminders', fn (Blueprint $table) => $table->unique(['user_id', 'business_id'], 'zakat_reminders_one'));
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('zakat_reminders');
        Schema::dropIfExists('zakat_payments');
        Schema::dropIfExists('zakat_sheets');
    }
};
