<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * M79.11 The final settlement of somebody who leaves a job, and its lines:
 * what the software worked out (proposed_paisa, how) beside what a person
 * decided (amount_paisa, included, reason). Written only by
 * App\Modules\StaffLeaving\Support\Settlements. Added by hand (batch 26).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('staff_leavings', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('business_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('employee_id')->constrained('employees');
            $table->foreignUuid('party_id')->constrained('parties');
            // FS-0001 in this business.
            $table->string('number', 20);
            $table->string('state', 10)->default('draft');
            // Goes up with every change, so nobody approves figures they have not seen.
            $table->unsignedInteger('version')->default(1);
            // Why the job ended (StaffLeaving::WHYS), and what the law asks by.
            $table->string('why', 14);
            $table->string('job_kind', 10);
            $table->date('service_from');
            $table->date('last_day');
            $table->date('notice_on')->nullable();
            // Encrypted (App\Support\Security\EncryptsSensitive): it may say something about health or a quarrel.
            $table->text('note_enc')->nullable();
            // As they were when it was approved.
            $table->string('name', 100);
            $table->string('post', 60)->nullable();
            // Years of service, pay, what stands on the books: what the page and the paper say beside the lines.
            $table->jsonb('facts')->default('{}');
            $table->bigInteger('earn_paisa')->default(0);
            $table->bigInteger('cut_paisa')->default(0);
            $table->bigInteger('advance_paisa')->default(0);
            $table->bigInteger('net_paisa')->default(0);
            // What the person owes when more is taken off than there is; it goes to 1110.
            $table->bigInteger('short_paisa')->default(0);
            // On 2020 for the person just before the approval: salary not paid yet.
            $table->bigInteger('owed_before_paisa')->default(0);
            $table->date('pay_by')->nullable();
            $table->date('entry_date')->nullable();
            $table->uuid('form_key')->nullable();
            foreach (['created', 'checked', 'approved', 'reversed'] as $who) {
                $table->foreignUuid($who.'_by')->nullable()->constrained('users')->nullOnDelete();
            }
            $table->timestamp('checked_at')->nullable();
            $table->timestamp('approved_at')->nullable();
            $table->timestamp('reversed_at')->nullable();
            $table->string('reverse_reason', 250)->nullable();
            $table->timestamps();

            $table->unique(['business_id', 'number']);
            $table->unique(['business_id', 'form_key']);
            $table->index(['business_id', 'state', 'last_day']);
            $table->index('employee_id');
        });

        Schema::create('staff_leaving_lines', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('business_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('staff_leaving_id')->constrained('staff_leavings')->cascadeOnDelete();
            // What it is (StaffLeavingLine::KEYS), and its own place: "wages:2026-12", "gratuity", "hand:<uuid>".
            $table->string('key', 14);
            $table->string('slot', 50);
            $table->string('side', 8);
            // The words of a line written by hand.
            $table->string('name', 120)->nullable();
            // What the software worked out; empty when it does not know.
            $table->bigInteger('proposed_paisa')->nullable();
            $table->boolean('proposed_in')->default(true);
            $table->bigInteger('amount_paisa')->default(0);
            $table->boolean('included')->default(true);
            // Changed by a person: working it out again leaves the amount alone.
            $table->boolean('by_hand')->default(false);
            $table->string('reason', 200)->nullable();
            $table->foreignUuid('changed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->jsonb('how')->default('{}');
            $table->unsignedSmallInteger('sort')->default(0);
            $table->timestamps();

            $table->unique(['staff_leaving_id', 'slot']);
            // Which months a settlement pays (the salary sheet leaves the person out).
            $table->index(['business_id', 'slot']);
        });

        DB::statement("ALTER TABLE staff_leavings ADD CONSTRAINT staff_leavings_lists_check CHECK (state IN ('draft', 'checked', 'approved', 'reversed', 'dropped') AND why IN ('resigned', 'terminated', 'no_work', 'health', 'misconduct', 'retired', 'contract_over', 'died', 'agreed') AND job_kind IN ('permanent', 'temporary'))");
        DB::statement('ALTER TABLE staff_leavings ADD CONSTRAINT staff_leavings_days_check CHECK (service_from <= last_day AND (notice_on IS NULL OR notice_on <= last_day))');
        DB::statement('ALTER TABLE staff_leavings ADD CONSTRAINT staff_leavings_sum_check CHECK (earn_paisa >= 0 AND cut_paisa >= 0 AND advance_paisa >= 0 AND net_paisa >= 0 AND short_paisa >= 0 AND net_paisa - short_paisa = earn_paisa - cut_paisa - advance_paisa AND (net_paisa = 0 OR short_paisa = 0))');
        // One that is still open for a person, and one that stands for a last day.
        DB::statement("CREATE UNIQUE INDEX staff_leavings_one_open ON staff_leavings (employee_id) WHERE state IN ('draft', 'checked')");
        DB::statement("CREATE UNIQUE INDEX staff_leavings_one_day ON staff_leavings (employee_id, last_day) WHERE state IN ('draft', 'checked', 'approved')");
        DB::statement("ALTER TABLE staff_leaving_lines ADD CONSTRAINT staff_leaving_lines_check CHECK (side IN ('earn', 'cut', 'advance') AND amount_paisa >= 0 AND (proposed_paisa IS NULL OR proposed_paisa >= 0))");
    }

    public function down(): void
    {
        Schema::dropIfExists('staff_leaving_lines');
        Schema::dropIfExists('staff_leavings');
    }
};
