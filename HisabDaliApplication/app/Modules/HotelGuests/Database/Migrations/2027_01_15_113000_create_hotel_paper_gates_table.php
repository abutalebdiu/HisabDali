<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * M69.03 The lawyer's opinion without which no hotel keeps the number or
 * picture of a guest's identity paper (batch 41), on the pattern of
 * sack_advance_permits. One row that nobody shut = open for the platform;
 * no row = shut, which is how it starts. A row is never deleted or changed,
 * only shut with a reason. Written by Support\PaperGates only.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('hotel_paper_gates', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('lawyer', 150);
            $table->date('opinion_on');
            $table->string('words', 2000);
            // Days after leaving that a paper is kept, then it goes by itself.
            $table->unsignedSmallInteger('keep_days');
            $table->boolean('pictures')->default(false);
            $table->foreignUuid('opened_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('shut_at')->nullable();
            $table->foreignUuid('shut_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('shut_reason', 500)->nullable();
            $table->timestamps();
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE hotel_paper_gates ADD CONSTRAINT hotel_paper_gates_shut_check CHECK ((shut_at IS NULL) = (shut_reason IS NULL))');
            DB::statement('CREATE UNIQUE INDEX hotel_paper_gates_open_unique ON hotel_paper_gates ((1)) WHERE shut_at IS NULL');
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('hotel_paper_gates');
    }
};
