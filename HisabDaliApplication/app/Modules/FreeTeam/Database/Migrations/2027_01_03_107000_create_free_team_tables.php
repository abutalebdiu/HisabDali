<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * M47.04 What the team and the subcontractors of a freelancer or an IT
 * agency are paid. The people are parties of M10; what they are owed is read
 * from the ledger (2020 or 2010), never kept here. Every sum is in taka,
 * paisa. Added by hand (batch 29).
 */
return new class extends Migration
{
    public function up(): void
    {
        // A person of M10 who works for the agency: a member of the team (owed on 2020) or a subcontractor (owed on 2010).
        Schema::create('free_team_people', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('business_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('party_id')->constrained('parties')->restrictOnDelete();
            $table->string('kind', 20);
            // The login behind the person, on wish: sees the own page.
            $table->foreignUuid('membership_id')->nullable()->constrained('memberships')->nullOnDelete();
            $table->string('skill', 80)->nullable();
            // What is usually agreed; only proposed on the forms.
            $table->bigInteger('hour_paisa')->nullable();
            $table->integer('percent_bp')->nullable();
            $table->string('note', 200)->nullable();
            $table->timestamp('archived_at')->nullable();
            $table->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['business_id', 'party_id']);
            $table->unique('membership_id');
        });

        // Work agreed with a person for a project: a sum for a piece, or percent of the money the project brings in.
        Schema::create('free_team_works', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('business_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('project_id')->constrained('free_projects')->restrictOnDelete();
            $table->foreignUuid('person_id')->constrained('free_team_people')->restrictOnDelete();
            $table->string('basis', 20);
            $table->string('what', 120);
            $table->bigInteger('total_paisa')->nullable();
            $table->integer('percent_bp')->nullable();
            $table->date('agreed_on');
            $table->date('due_on')->nullable();
            $table->string('state', 20)->default('open');
            $table->string('state_reason', 250)->nullable();
            $table->string('note', 250)->nullable();
            $table->uuid('form_key');
            $table->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['business_id', 'form_key']);
            $table->index(['project_id', 'state']);
            $table->index(['person_id', 'state']);
        });

        // What was earned, each with its voucher free_team; it stands while the voucher stands.
        Schema::create('free_team_earnings', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('business_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('person_id')->constrained('free_team_people')->restrictOnDelete();
            $table->foreignUuid('project_id')->constrained('free_projects')->restrictOnDelete();
            $table->foreignUuid('work_id')->nullable()->constrained('free_team_works')->restrictOnDelete();
            $table->string('basis', 20);
            $table->date('on_day');
            // Hours: approved minutes up to this day that nothing was written for yet, and the taka of an hour.
            $table->integer('minutes')->nullable();
            $table->bigInteger('hour_paisa')->nullable();
            // Percent: of which sum of money, all of it so far.
            $table->integer('percent_bp')->nullable();
            $table->bigInteger('base_paisa')->nullable();
            $table->bigInteger('amount_paisa');
            $table->string('what', 160)->nullable();
            // Why more than was agreed.
            $table->string('over_reason', 250)->nullable();
            $table->foreignUuid('voucher_id')->unique()->constrained('vouchers')->restrictOnDelete();
            $table->uuid('form_key');
            $table->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['business_id', 'form_key']);
            $table->index(['person_id', 'project_id']);
            $table->index('work_id');
            $table->index(['project_id', 'on_day']);
        });

        // People paid at one time, and what each got with its voucher free_team_pay.
        Schema::create('free_team_runs', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('business_id')->constrained()->cascadeOnDelete();
            $table->date('paid_on');
            $table->foreignUuid('account_id')->constrained('accounts')->restrictOnDelete();
            $table->string('reference', 60)->nullable();
            $table->string('note', 120)->nullable();
            $table->uuid('form_key');
            $table->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['business_id', 'form_key']);
            $table->index(['business_id', 'paid_on']);
        });

        Schema::create('free_team_payments', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('business_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('run_id')->constrained('free_team_runs')->cascadeOnDelete();
            $table->foreignUuid('person_id')->constrained('free_team_people')->restrictOnDelete();
            $table->bigInteger('amount_paisa');
            $table->foreignUuid('voucher_id')->unique()->constrained('vouchers')->restrictOnDelete();
            $table->timestamps();
            $table->unique(['run_id', 'person_id']);
            $table->index('person_id');
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement("ALTER TABLE free_team_people ADD CONSTRAINT free_team_people_kind_check CHECK (kind IN ('member', 'subcontractor'))");
            DB::statement('ALTER TABLE free_team_people ADD CONSTRAINT free_team_people_rate_check CHECK ((hour_paisa IS NULL OR hour_paisa > 0) AND (percent_bp IS NULL OR percent_bp BETWEEN 1 AND 10000))');
            DB::statement("ALTER TABLE free_team_works ADD CONSTRAINT free_team_works_state_check CHECK (state IN ('open', 'done', 'cancelled'))");
            DB::statement("ALTER TABLE free_team_works ADD CONSTRAINT free_team_works_basis_check CHECK ((basis = 'piece' AND total_paisa > 0 AND percent_bp IS NULL) OR (basis = 'percent' AND percent_bp BETWEEN 1 AND 10000 AND total_paisa IS NULL))");
            DB::statement("ALTER TABLE free_team_earnings ADD CONSTRAINT free_team_earnings_basis_check CHECK (amount_paisa > 0 AND ((basis = 'hours' AND minutes > 0 AND hour_paisa > 0) OR basis = 'piece' OR (basis = 'percent' AND percent_bp > 0 AND base_paisa > 0)))");
            DB::statement('ALTER TABLE free_team_payments ADD CONSTRAINT free_team_payments_sum_check CHECK (amount_paisa > 0)');
        }
    }

    public function down(): void
    {
        foreach (['free_team_payments', 'free_team_runs', 'free_team_earnings', 'free_team_works', 'free_team_people'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
