<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * M50.04, M51.03 Big repairs of a building, projects and events of a club.
 * The row has the id of its operation (type building_work or club_program),
 * which holds the number and the state; what was spent and given is read from
 * the ledger, never kept here. Written by
 * App\Modules\CommunityWorks\Support\Works only. Added by hand (batch 31).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('community_works', function (Blueprint $table) {
            // The same as operation_id.
            $table->uuid('id')->primary();
            $table->foreignUuid('operation_id')->unique()->constrained('operations')->cascadeOnDelete();
            $table->foreignUuid('business_id')->constrained()->cascadeOnDelete();
            $table->string('type', 20);
            // An event of one or a few days, not a project; only of a club.
            $table->boolean('is_event')->default(false);
            $table->string('name', 120);
            $table->string('place', 160)->nullable();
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
            $table->index(['business_id', 'type', 'starts_on']);
            $table->index('fund_id');
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE community_works ADD CONSTRAINT community_works_id_check CHECK (id = operation_id)');
            DB::statement("ALTER TABLE community_works ADD CONSTRAINT community_works_type_check CHECK (type = 'club_program' OR (type = 'building_work' AND NOT is_event))");
            DB::statement('ALTER TABLE community_works ADD CONSTRAINT community_works_budget_check CHECK (budget_paisa IS NULL OR budget_paisa > 0)');
            DB::statement('ALTER TABLE community_works ADD CONSTRAINT community_works_days_check CHECK (ends_on IS NULL OR ends_on >= starts_on)');
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('community_works');
    }
};
