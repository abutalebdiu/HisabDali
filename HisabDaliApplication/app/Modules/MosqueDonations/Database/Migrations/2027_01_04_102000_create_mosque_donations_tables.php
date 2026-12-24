<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * M48.02 What is given to a mosque (batch 30). mosque_donations: one row
 * beside one voucher mosque_donation: which kind, which words, whether the
 * paper says the name, and for a box who counted it. The sum, the day, the
 * fund and the giver are those of the voucher, and only there. A row with a
 * reversed voucher counts no more. mosque_things: gifts that are not money
 * (rice, a carpet, cement), without any voucher; their worth is words.
 * Regular subscriptions are schedules (RegularDues\Support\DuePlans).
 * Written by App\Modules\MosqueDonations\Support only.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('mosque_donations', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('business_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('voucher_id')->unique()->constrained('vouchers')->restrictOnDelete();
            $table->string('kind', 20);
            // The mosque's own word for a gift of the kind "other".
            $table->string('kind_words', 60)->nullable();
            // The receipt says "a donor" and not the name.
            $table->boolean('hide_name')->default(false);
            // A box: its name, who counted, and how many notes of each on wish ({"500": 3}).
            $table->string('box', 60)->nullable();
            $table->jsonb('counted_by')->nullable();
            $table->jsonb('notes')->nullable();
            // Many people written on one collecting sheet.
            $table->uuid('sheet_key')->nullable();
            $table->uuid('form_key')->nullable();
            $table->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['business_id', 'form_key']);
            $table->index(['business_id', 'kind']);
            $table->index(['business_id', 'sheet_key']);
        });

        Schema::create('mosque_things', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('business_id')->constrained()->cascadeOnDelete();
            $table->integer('number');
            $table->foreignUuid('party_id')->nullable()->constrained('parties')->nullOnDelete();
            $table->boolean('hide_name')->default(false);
            $table->date('got_on');
            $table->string('what', 120);
            $table->string('how_much', 80)->nullable();
            $table->string('worth_words', 80)->nullable();
            $table->string('note', 200)->nullable();
            $table->timestamp('cancelled_at')->nullable();
            $table->string('cancel_reason', 200)->nullable();
            $table->uuid('form_key')->nullable();
            $table->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['business_id', 'number']);
            $table->unique(['business_id', 'form_key']);
            $table->index(['business_id', 'got_on']);
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement("ALTER TABLE mosque_donations ADD CONSTRAINT mosque_donations_kind_check CHECK (kind IN ('gift', 'subscription', 'zakat', 'fitra', 'orphan', 'other', 'box'))");
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('mosque_things');
        Schema::dropIfExists('mosque_donations');
    }
};
