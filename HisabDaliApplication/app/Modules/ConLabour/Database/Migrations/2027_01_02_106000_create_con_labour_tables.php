<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * M45.03 Labour of a contractor. The wage book itself is that of M07
 * (labour_workers, labour_attendances, labour_wage_payments); these tables
 * hold only what it cannot say: which form a row came with, its trade and
 * overtime, what a gang asks for each trade, jobs given for a fixed price,
 * and the payments made at one time. Added by hand (batch 28).
 */
return new class extends Migration
{
    public function up(): void
    {
        // One saved sheet of a day and site: a form sent twice is saved once.
        Schema::create('con_labour_sheets', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('business_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('project_id')->constrained('con_projects')->restrictOnDelete();
            $table->date('worked_on');
            $table->uuid('form_key');
            $table->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['business_id', 'form_key']);
            $table->index(['project_id', 'worked_on']);
        });

        // Trade and overtime of an attendance row (its wage = days × rate + hours × rate per hour).
        Schema::create('con_attendance_details', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('business_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('attendance_id')->unique()->constrained('labour_attendances')->cascadeOnDelete();
            $table->foreignUuid('sheet_id')->nullable()->constrained('con_labour_sheets')->nullOnDelete();
            $table->boolean('is_gang')->default(false);
            $table->string('trade', 20)->nullable();
            $table->decimal('overtime_hours', 6, 2)->nullable();
            $table->bigInteger('overtime_rate_paisa')->nullable();
            $table->timestamps();
        });

        // Rates of one worker or gang leader: a trade of the gang per day, or "overtime" per hour.
        Schema::create('con_labour_rates', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('business_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('party_id')->constrained('parties')->cascadeOnDelete();
            $table->string('kind', 20);
            $table->bigInteger('rate_paisa');
            $table->foreignUuid('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['business_id', 'party_id', 'kind']);
        });

        // A piece of work given to a gang for a fixed price.
        Schema::create('con_gang_jobs', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('business_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('project_id')->constrained('con_projects')->restrictOnDelete();
            $table->foreignUuid('party_id')->constrained('parties')->restrictOnDelete();
            $table->string('what', 120);
            $table->string('unit', 30)->nullable();
            $table->decimal('quantity', 14, 3)->nullable();
            $table->bigInteger('rate_paisa')->nullable();
            // The whole sum agreed: quantity × rate, or typed.
            $table->bigInteger('total_paisa');
            $table->date('agreed_on');
            $table->string('state', 20)->default('open');
            $table->string('state_reason', 250)->nullable();
            $table->string('note', 250)->nullable();
            $table->uuid('form_key');
            $table->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['business_id', 'form_key']);
            $table->index(['project_id', 'state']);
            $table->index(['business_id', 'party_id']);
        });

        // Work measured of a job: its wage is the attendance row (pay basis "contract").
        Schema::create('con_gang_works', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('business_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('job_id')->constrained('con_gang_jobs')->restrictOnDelete();
            $table->foreignUuid('attendance_id')->unique()->constrained('labour_attendances')->restrictOnDelete();
            $table->decimal('quantity', 14, 3)->nullable();
            // Why more was done than agreed.
            $table->string('over_reason', 250)->nullable();
            $table->uuid('form_key');
            $table->timestamps();
            $table->unique(['business_id', 'form_key']);
            $table->index('job_id');
        });

        // People paid at one time, and the wage payment of each.
        Schema::create('con_wage_runs', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('business_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('project_id')->nullable()->constrained('con_projects')->nullOnDelete();
            $table->date('paid_on');
            $table->foreignUuid('account_id')->constrained('accounts')->restrictOnDelete();
            $table->string('note', 120)->nullable();
            $table->uuid('form_key');
            $table->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['business_id', 'form_key']);
            $table->index(['business_id', 'paid_on']);
        });

        Schema::create('con_wage_run_rows', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('business_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('run_id')->constrained('con_wage_runs')->cascadeOnDelete();
            $table->foreignUuid('wage_payment_id')->unique()->constrained('labour_wage_payments')->cascadeOnDelete();
            $table->timestamps();
            $table->index('run_id');
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE con_attendance_details ADD CONSTRAINT con_attendance_details_overtime_check CHECK ((overtime_hours IS NULL) = (overtime_rate_paisa IS NULL) AND (overtime_hours IS NULL OR overtime_hours > 0) AND (overtime_rate_paisa IS NULL OR overtime_rate_paisa >= 0))');
            DB::statement('ALTER TABLE con_labour_rates ADD CONSTRAINT con_labour_rates_rate_check CHECK (rate_paisa > 0)');
            DB::statement("ALTER TABLE con_gang_jobs ADD CONSTRAINT con_gang_jobs_state_check CHECK (state IN ('open', 'done', 'cancelled'))");
            DB::statement('ALTER TABLE con_gang_jobs ADD CONSTRAINT con_gang_jobs_sum_check CHECK (total_paisa > 0 AND (quantity IS NULL OR quantity > 0) AND (rate_paisa IS NULL OR rate_paisa > 0))');
            DB::statement('ALTER TABLE con_gang_works ADD CONSTRAINT con_gang_works_quantity_check CHECK (quantity IS NULL OR quantity > 0)');
        }
    }

    public function down(): void
    {
        foreach (['con_wage_run_rows', 'con_wage_runs', 'con_gang_works', 'con_gang_jobs', 'con_labour_rates', 'con_attendance_details', 'con_labour_sheets'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
