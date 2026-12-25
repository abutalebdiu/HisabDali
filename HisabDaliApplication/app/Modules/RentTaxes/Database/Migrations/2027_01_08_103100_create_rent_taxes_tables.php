<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * M55.06 Holding tax, land tax and other yearly papers of a house, in one to
 * four parts (batch 34). Office, number, words and sums are encrypted; the
 * days stay readable, because the job looks for them. Whether a part is paid
 * is read from its voucher. Made with "php artisan hisab:crud rent_taxes",
 * then edited by hand; written by App\Modules\RentTaxes only.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('rent_taxes', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('business_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('house_id')->constrained('rent_houses', 'asset_id')->cascadeOnDelete();
            $table->string('kind', 10)->default('holding');
            // "2026-27" or "1433", as the person writes it.
            $table->string('year', 20);
            // Encrypted: office, number (of the holding or the paper), words.
            $table->text('data_enc')->nullable();
            $table->uuid('form_key')->nullable();
            $table->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['business_id', 'house_id']);
            $table->unique(['business_id', 'form_key']);
        });

        Schema::create('rent_tax_parts', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('business_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('tax_id')->constrained('rent_taxes')->cascadeOnDelete();
            $table->smallInteger('no');
            $table->date('due_on')->nullable();
            // Encrypted: paisa, the sum on the paper of the office.
            $table->text('data_enc')->nullable();
            // The expense it was paid with; paid = this voucher stands.
            $table->foreignUuid('voucher_id')->nullable()->unique()->constrained()->nullOnDelete();
            // Which notices went out: the first, the second, the one after the day.
            $table->timestamp('told_first_at')->nullable();
            $table->timestamp('told_second_at')->nullable();
            $table->timestamp('told_late_at')->nullable();
            $table->timestamps();
            $table->unique(['tax_id', 'no']);
            $table->index('due_on');
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement("ALTER TABLE rent_taxes ADD CONSTRAINT rent_taxes_check CHECK (kind IN ('holding', 'land', 'licence', 'insurance', 'other'))");
            DB::statement('ALTER TABLE rent_tax_parts ADD CONSTRAINT rent_tax_parts_check CHECK (no BETWEEN 1 AND 4)');
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('rent_tax_parts');
        Schema::dropIfExists('rent_taxes');
    }
};
