<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * M46.02 What a printing job costs and what is asked for it (batch 28): the
 * answers of the page ("data"), the rates of that day ("rates") and the
 * figures worked out from them ("result"), so an estimate stays as it was
 * whatever happens to the rates. Written by
 * App\Modules\PressEstimates\Support\Estimates.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('press_estimates', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('business_id')->constrained('businesses')->cascadeOnDelete();
            // Own running number of the business, "হিসাব ১২".
            $table->unsignedInteger('serial');
            $table->string('kind', 10);
            $table->string('name', 120);
            // A customer with an account, or only a name (and mobile), or nobody yet.
            $table->foreignUuid('party_id')->nullable()->constrained('parties')->nullOnDelete();
            $table->string('customer_name', 100)->nullable();
            $table->string('mobile', 20)->nullable();
            $table->jsonb('data');
            $table->jsonb('rates');
            $table->jsonb('result');
            // The quotation made from it (M12.07).
            $table->foreignUuid('quotation_id')->nullable()->constrained('quotations')->nullOnDelete();
            // Which quantities went into it, and the number of the first of its lines there: a quotation can hold several estimates.
            $table->jsonb('quoted_options')->nullable();
            $table->smallInteger('quoted_line')->nullable();
            $table->text('notes')->nullable();
            $table->uuid('form_key');
            $table->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['business_id', 'serial']);
            $table->unique(['business_id', 'form_key']);
            $table->index(['business_id', 'created_at']);
            $table->index('quotation_id');
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement("ALTER TABLE press_estimates ADD CONSTRAINT press_estimates_kind_check CHECK (kind IN ('card', 'leaflet', 'poster', 'book', 'memo', 'packet', 'sticker', 'other'))");
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('press_estimates');
    }
};
