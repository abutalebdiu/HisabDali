<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * M55.02 What was agreed with a tenant and the rises of the rent that were
 * confirmed (batch 34). Every sum and word is encrypted; the days stay
 * readable because the notices look for them. The advance itself is in the
 * books (App\Modules\RentMoney), never here. Made with "php artisan
 * hisab:crud rent_agreements", then edited by hand; written by
 * App\Modules\RentTerms only.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('rent_agreements', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('business_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('tenancy_id')->constrained('rent_tenancies')->cascadeOnDelete();
            $table->string('status', 10)->default('open');
            $table->date('starts_on');
            // The last day as agreed; empty = no end was agreed.
            $table->date('ends_on')->nullable();
            // The last day it really held: another one follows, or it was ended.
            $table->date('closed_on')->nullable();
            // The first day of the month of the next rise that the agreement speaks of.
            $table->date('rise_on')->nullable();
            // Told once each: the step (days before the end) and the month of the rise.
            $table->smallInteger('told_step')->nullable();
            $table->date('told_rise_on')->nullable();
            // Encrypted: rent, day of the month, advance agreed, taken from the advance a month, rise, notice, who pays what, words.
            $table->text('data_enc');
            $table->uuid('form_key')->nullable();
            $table->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['business_id', 'status']);
            $table->unique(['tenancy_id', 'starts_on']);
            $table->unique(['business_id', 'form_key']);
        });

        Schema::create('rent_agreement_rents', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('business_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('agreement_id')->constrained('rent_agreements')->cascadeOnDelete();
            // The first day of a month.
            $table->date('from_month');
            // The month the agreement spoke of.
            $table->date('was_due_on')->nullable();
            $table->boolean('skipped')->default(false);
            // Encrypted: the rent of a whole month from then on.
            $table->text('data_enc')->nullable();
            $table->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index('business_id');
            $table->unique(['agreement_id', 'from_month']);
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement("ALTER TABLE rent_agreements ADD CONSTRAINT rent_agreements_check CHECK (status IN ('open', 'closed') AND (ends_on IS NULL OR ends_on >= starts_on) AND (closed_on IS NULL OR closed_on >= starts_on) AND ((status = 'closed') = (closed_on IS NOT NULL)))");
            DB::statement("CREATE UNIQUE INDEX rent_agreements_open_unique ON rent_agreements (tenancy_id) WHERE status = 'open'");
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('rent_agreement_rents');
        Schema::dropIfExists('rent_agreements');
    }
};
