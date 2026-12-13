<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * M26.10 The data rows of an import (SRS R1 Part 7 §7.10, table
 * import_rows): the cells as read from the file (text only, never run),
 * and after each preview the row's result (ok, create, error), its errors
 * (column and message, MSG-M26.10-01) and the cleaned values. After the
 * confirm, record_id is the item or party the row made or used.
 * Added by hand.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('import_rows', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('import_id')->constrained('imports')->cascadeOnDelete();
            $table->foreignUuid('business_id')->constrained()->cascadeOnDelete();
            // Row number in the file (the header is usually row 1).
            $table->unsignedInteger('row_no');
            $table->jsonb('cells');
            $table->string('result', 10)->nullable();
            $table->jsonb('errors')->nullable();
            $table->jsonb('values')->nullable();
            $table->string('note', 250)->nullable();
            $table->string('record_type', 20)->nullable();
            $table->uuid('record_id')->nullable();
            $table->timestamp('created_at')->useCurrent();
            $table->unique(['import_id', 'row_no']);
            $table->index(['import_id', 'result']);
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement("ALTER TABLE import_rows ADD CONSTRAINT import_rows_result_check CHECK (result IS NULL OR result IN ('ok', 'create', 'error'))");
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('import_rows');
    }
};
