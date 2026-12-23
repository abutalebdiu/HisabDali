<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * M46.03 What of a printing job went out, when and with whom, in parts too (batch 29). Written by
 * App\Modules\PressDeliveries\Support\Deliveries. No stock and no money moves here. One that was taken back stays,
 * with the reason, and counts for nothing.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('press_deliveries', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('business_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('job_id')->constrained('press_jobs')->cascadeOnDelete();
            // Own running number of the business, on the slip.
            $table->unsignedInteger('serial');
            $table->date('given_on');
            $table->integer('pieces');
            $table->integer('packets')->nullable();
            $table->string('way', 10);
            $table->string('taken_by', 100)->nullable();
            // Number of the courier's paper.
            $table->string('courier_no', 80)->nullable();
            $table->string('place', 200)->nullable();
            $table->string('note', 300)->nullable();
            // Nothing more will come, also when fewer than ordered went out.
            $table->boolean('last')->default(false);
            $table->timestampTz('cancelled_at')->nullable();
            $table->string('cancel_reason', 200)->nullable();
            $table->foreignUuid('cancelled_by')->nullable()->constrained('users')->nullOnDelete();
            $table->uuid('form_key');
            $table->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['business_id', 'serial']);
            $table->unique(['business_id', 'form_key']);
            $table->index('job_id');
            $table->index(['business_id', 'given_on']);
        });

        DB::statement('ALTER TABLE press_deliveries ADD CONSTRAINT press_deliveries_pieces_check CHECK (pieces > 0)');
        DB::statement("ALTER TABLE press_deliveries ADD CONSTRAINT press_deliveries_way_check CHECK (way IN ('customer', 'own', 'courier', 'other'))");
    }

    public function down(): void
    {
        Schema::dropIfExists('press_deliveries');
    }
};
