<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * M48.04 Building and repair of a mosque. The row has the id of its operation
 * (type mosque_project), which holds the number (MJ-…) and the state; what
 * was spent and given is read from the ledger, never kept here. Written by
 * App\Modules\MosqueCosts\Support\Projects only. Added by hand (batch 30).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('mosque_projects', function (Blueprint $table) {
            // The same as operation_id.
            $table->uuid('id')->primary();
            $table->foreignUuid('operation_id')->unique()->constrained('operations')->cascadeOnDelete();
            $table->foreignUuid('business_id')->constrained()->cascadeOnDelete();
            $table->string('name', 120);
            // The fund its costs usually come from; null = the general one.
            $table->foreignUuid('fund_id')->nullable()->constrained('funds')->nullOnDelete();
            $table->bigInteger('budget_paisa')->nullable();
            $table->date('starts_on');
            $table->date('ends_on')->nullable();
            $table->string('notes', 1000)->nullable();
            $table->uuid('form_key')->nullable();
            $table->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['business_id', 'form_key']);
            $table->index(['business_id', 'starts_on']);
            $table->index('fund_id');
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE mosque_projects ADD CONSTRAINT mosque_projects_id_check CHECK (id = operation_id)');
            DB::statement('ALTER TABLE mosque_projects ADD CONSTRAINT mosque_projects_budget_check CHECK (budget_paisa IS NULL OR budget_paisa > 0)');
            DB::statement('ALTER TABLE mosque_projects ADD CONSTRAINT mosque_projects_days_check CHECK (ends_on IS NULL OR ends_on >= starts_on)');
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('mosque_projects');
    }
};
