<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** M45.03 Advances of day workers and gang leaders: given, taken off wages, come back in money. Added by hand (batch 29). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('con_labour_advances', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('business_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('party_id')->constrained('parties')->restrictOnDelete();
            // The site it was given for; only for reading, the money belongs to the person.
            $table->foreignUuid('project_id')->nullable()->constrained('con_projects')->nullOnDelete();
            $table->string('kind', 10);
            $table->date('day');
            $table->bigInteger('amount_paisa');
            $table->foreignUuid('account_id')->nullable()->constrained('accounts')->restrictOnDelete();
            // Taken off at this time of paying.
            $table->foreignUuid('run_id')->nullable()->constrained('con_wage_runs')->cascadeOnDelete();
            $table->string('note', 120)->nullable();
            $table->uuid('form_key')->nullable();
            $table->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('undone_at')->nullable();
            $table->foreignUuid('undone_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('undone_reason', 250)->nullable();
            $table->timestamps();
            $table->unique(['business_id', 'form_key']);
            $table->unique(['run_id', 'party_id']);
            $table->index(['business_id', 'party_id', 'day']);
            $table->index('project_id');
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement("ALTER TABLE con_labour_advances ADD CONSTRAINT con_labour_advances_kind_check CHECK (kind IN ('given', 'taken', 'back') AND (kind = 'taken') = (account_id IS NULL) AND (kind = 'taken') = (run_id IS NOT NULL))");
            DB::statement('ALTER TABLE con_labour_advances ADD CONSTRAINT con_labour_advances_amount_check CHECK (amount_paisa > 0)');
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('con_labour_advances');
    }
};
