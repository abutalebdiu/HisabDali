<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** M62.03 Which piece went from which step to which, when and by whom (batch 37); the last one can be taken back. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('tailor_moves', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('business_id')->constrained('businesses')->cascadeOnDelete();
            $table->foreignUuid('piece_id')->constrained('tailor_pieces')->cascadeOnDelete();
            $table->string('from_step', 10);
            $table->string('to_step', 10);
            $table->foreignUuid('made_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('made_at');
            $table->timestampTz('undone_at')->nullable();
            $table->index(['piece_id', 'made_at']);
            $table->index(['business_id', 'made_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('tailor_moves');
    }
};
