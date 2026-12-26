<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * M58.04 One feed given to several cows of a dairy farm on a day (batch 35),
 * as he typed it, so that it can be shown and written again the next day.
 * What each cow got and what it cost stands in livestock_records (same
 * form_key) and the books; whether it still stands is read from there.
 * Written by App\Modules\DairyCosts\Support\Feedings only.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('dairy_feedings', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('business_id')->constrained()->cascadeOnDelete();
            $table->date('done_on');
            $table->string('name', 100);
            // none (own field, no money), stock or bought.
            $table->string('source', 6);
            $table->decimal('qty', 14, 3)->nullable();
            $table->string('unit', 10)->nullable();
            $table->foreignUuid('item_id')->nullable()->constrained('items')->nullOnDelete();
            $table->foreignUuid('stock_location_id')->nullable()->constrained('stock_locations')->nullOnDelete();
            // Only of something bought: what he paid that time, so that the next day can start from it.
            $table->bigInteger('paid_paisa')->nullable();
            $table->string('pay', 3)->nullable();
            $table->foreignUuid('payment_account_id')->nullable()->constrained('accounts')->nullOnDelete();
            $table->foreignUuid('party_id')->nullable()->constrained('parties')->nullOnDelete();
            // all, milking or chosen.
            $table->string('who', 8);
            // Of chosen cows, or when each got an own share: unit id => share.
            $table->jsonb('shares')->nullable();
            $table->boolean('alike')->default(true);
            $table->uuid('form_key');
            $table->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['business_id', 'form_key']);
            $table->index(['business_id', 'done_on']);
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement("ALTER TABLE dairy_feedings ADD CONSTRAINT dairy_feedings_check CHECK (source IN ('none', 'stock', 'bought') AND who IN ('all', 'milking', 'chosen') AND coalesce(qty, 1) > 0 AND coalesce(paid_paisa, 1) > 0)");
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('dairy_feedings');
    }
};
