<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * M35.01 to M35.03 QR codes of a business, its assets and its lots; what the
 * public page shows (per kind and per code); the farm's agreement that its
 * name may be shown; and how often a page was opened each day (a number
 * only, nothing about who). Written only by QrCodes, QrConsents and QrScans.
 * Added by hand (batch 18).
 *
 * The record is kind + subject_id and not "asset_id": AssetRegister counts
 * every table with an asset_id column as a use that blocks deleting it.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('qr_codes', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('business_id')->constrained('businesses')->cascadeOnDelete();
            $table->string('kind', 10);
            $table->uuid('subject_id');
            // Random; the web address holds the token, the sticker also has the number for typing by hand.
            $table->string('token', 40)->unique();
            $table->string('number', 16)->unique();
            $table->string('state', 10)->default('on');
            // {field: true or false}; empty = as set for the kind (qr_show_settings).
            $table->jsonb('shows')->nullable();
            $table->uuid('replaced_by_id')->nullable();
            $table->timestamp('changed_at')->nullable();
            // Stopped by HisabDali: stays so whatever the owner does.
            $table->timestamp('stopped_at')->nullable();
            $table->foreignUuid('stopped_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('stopped_reason', 300)->nullable();
            $table->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['business_id', 'kind', 'state']);
            $table->index(['kind', 'subject_id']);
        });

        Schema::table('qr_codes', function (Blueprint $table) {
            $table->foreign('replaced_by_id')->references('id')->on('qr_codes')->nullOnDelete();
        });

        Schema::create('qr_show_settings', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('business_id')->constrained('businesses')->cascadeOnDelete();
            $table->string('kind', 10);
            $table->jsonb('shows');
            $table->timestamps();

            $table->unique(['business_id', 'kind']);
        });

        Schema::create('qr_consents', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('business_id')->constrained('businesses')->cascadeOnDelete();
            // What was agreed to; today only farm_name.
            $table->string('topic', 20);
            $table->foreignUuid('given_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('given_at');
            $table->foreignUuid('withdrawn_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('withdrawn_at')->nullable();
            $table->timestamps();

            $table->index(['business_id', 'topic']);
        });

        Schema::create('qr_scans', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('business_id')->constrained('businesses')->cascadeOnDelete();
            $table->foreignUuid('qr_code_id')->constrained('qr_codes')->cascadeOnDelete();
            $table->date('day');
            $table->unsignedInteger('scans')->default(0);

            $table->unique(['qr_code_id', 'day']);
            $table->index(['business_id', 'day']);
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement("ALTER TABLE qr_codes ADD CONSTRAINT qr_codes_kind_check CHECK (kind IN ('business', 'asset', 'lot'))");
            DB::statement("ALTER TABLE qr_codes ADD CONSTRAINT qr_codes_state_check CHECK (state IN ('on', 'off', 'replaced'))");
            DB::statement("ALTER TABLE qr_show_settings ADD CONSTRAINT qr_show_settings_kind_check CHECK (kind IN ('business', 'asset', 'lot'))");
            // One code in use for each record; one agreement in force for each topic.
            DB::statement("CREATE UNIQUE INDEX qr_codes_one_current ON qr_codes (business_id, kind, subject_id) WHERE state <> 'replaced'");
            DB::statement('CREATE UNIQUE INDEX qr_consents_one_now ON qr_consents (business_id, topic) WHERE withdrawn_at IS NULL');
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('qr_scans');
        Schema::dropIfExists('qr_consents');
        Schema::dropIfExists('qr_show_settings');
        Schema::dropIfExists('qr_codes');
    }
};
