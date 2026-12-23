<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * M45.01 The projects (sites) of a contractor (batch 28).
 *
 * con_projects goes with an operation of type contract_project, which holds
 * the number (PJ-…), the name and the state; bills, costs, wages and
 * materials point at that operation in the books. con_project_changes is
 * extra work or work taken out: contract_paisa is the first sum with them.
 * con_progress is how much of the work is done, in percent, by day.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('con_projects', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('business_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('operation_id')->unique()->constrained('operations')->cascadeOnDelete();
            // The client.
            $table->foreignUuid('party_id')->constrained('parties');
            // The title of the operation too.
            $table->string('name', 120);
            $table->string('site_address', 250)->nullable();
            // As on the business: the key of the district, the name of the upazila.
            $table->string('district', 40)->nullable();
            $table->string('upazila', 100)->nullable();
            // The sum first agreed, and the sum now with the extra work; both empty while nothing is agreed.
            $table->unsignedBigInteger('base_paisa')->nullable();
            $table->unsignedBigInteger('contract_paisa')->nullable();
            $table->unsignedBigInteger('budget_materials_paisa')->nullable();
            $table->unsignedBigInteger('budget_wages_paisa')->nullable();
            $table->unsignedBigInteger('budget_hire_paisa')->nullable();
            $table->unsignedBigInteger('budget_other_paisa')->nullable();
            // Agreed with the client: hundredths of a percent kept back from each bill; months the contractor answers for defects.
            $table->unsignedSmallInteger('retention_bp')->nullable();
            $table->unsignedSmallInteger('defects_months')->nullable();
            $table->date('defects_until')->nullable();
            $table->date('starts_on');
            // Planned.
            $table->date('ends_on')->nullable();
            $table->date('handed_over_on')->nullable();
            $table->date('closed_on')->nullable();
            $table->boolean('is_government')->default(false);
            $table->string('tender_no', 80)->nullable();
            $table->string('work_order_no', 80)->nullable();
            $table->foreignUuid('manager_membership_id')->nullable()->constrained('memberships')->nullOnDelete();
            // The store of the site (kind "site"), made when goods first go there.
            $table->foreignUuid('store_id')->nullable()->constrained('stock_locations')->nullOnDelete();
            // The operation's status: planned, active, paused, completed, closed, cancelled.
            $table->string('state', 20)->default('planned');
            $table->string('notes', 1000)->nullable();
            $table->uuid('form_key')->nullable()->unique();
            $table->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['business_id', 'state', 'ends_on']);
            $table->index('party_id');
            $table->index('manager_membership_id');
        });

        Schema::create('con_project_changes', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('business_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('project_id')->constrained('con_projects')->cascadeOnDelete();
            $table->date('on_day');
            $table->string('what', 250);
            // Less work is minus.
            $table->bigInteger('amount_paisa');
            $table->string('paper_no', 80)->nullable();
            $table->uuid('form_key')->nullable()->unique();
            $table->timestamp('cancelled_at')->nullable();
            $table->foreignUuid('cancelled_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('cancel_reason', 250)->nullable();
            $table->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['project_id', 'on_day']);
        });

        Schema::create('con_progress', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('business_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('project_id')->constrained('con_projects')->cascadeOnDelete();
            $table->date('on_day');
            $table->unsignedSmallInteger('percent');
            $table->string('note', 250)->nullable();
            // Asked for when it is less than before.
            $table->string('reason', 250)->nullable();
            $table->uuid('form_key')->nullable()->unique();
            $table->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['project_id', 'on_day', 'created_at']);
            $table->index('business_id');
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE con_projects ADD CONSTRAINT con_projects_days CHECK (ends_on IS NULL OR ends_on >= starts_on)');
            DB::statement('ALTER TABLE con_projects ADD CONSTRAINT con_projects_retention CHECK (retention_bp IS NULL OR retention_bp <= 10000)');
            DB::statement('ALTER TABLE con_projects ADD CONSTRAINT con_projects_sums CHECK ((base_paisa IS NULL AND contract_paisa IS NULL) OR (base_paisa > 0 AND contract_paisa >= 0))');
            DB::statement('ALTER TABLE con_project_changes ADD CONSTRAINT con_project_changes_amount CHECK (amount_paisa <> 0)');
            DB::statement('ALTER TABLE con_progress ADD CONSTRAINT con_progress_percent CHECK (percent <= 100)');
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('con_progress');
        Schema::dropIfExists('con_project_changes');
        Schema::dropIfExists('con_projects');
    }
};
