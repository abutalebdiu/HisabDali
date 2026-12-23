<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * M46.01 A job of a printing press (batch 28). It is an operation of the type
 * press_job (JB-…, status); this row has the same id and keeps what needs a
 * column of its own. The steps of the work, the stock of paper and work done
 * outside (M46.03 to M46.05) come as tables of their own that name the job.
 * Written by App\Modules\PressJobs\Support\Jobs. Money is with the quotation
 * (M12.07) and nowhere here: price_paisa is what was agreed.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('press_jobs', function (Blueprint $table) {
            // The same as operation_id.
            $table->uuid('id')->primary();
            $table->foreignUuid('operation_id')->unique()->constrained('operations')->cascadeOnDelete();
            $table->foreignUuid('business_id')->constrained('businesses')->cascadeOnDelete();
            // Own running number of the business: "কাজ ১২".
            $table->unsignedInteger('serial');
            $table->string('state', 12)->default('planned');
            $table->foreignUuid('party_id')->nullable()->constrained('parties')->nullOnDelete();
            $table->string('customer_name', 100);
            $table->string('mobile', 20)->nullable();
            $table->string('kind', 10);
            $table->string('name', 120);
            $table->integer('quantity');
            $table->string('size', 120)->nullable();
            $table->string('paper', 200)->nullable();
            $table->string('colours', 80)->nullable();
            $table->string('finishing', 300)->nullable();
            $table->string('file_place', 200)->nullable();
            $table->text('notes')->nullable();
            $table->date('due_on');
            // "17:00", or null when only the day was agreed.
            $table->string('due_time', 5)->nullable();
            $table->boolean('urgent')->default(false);
            // The sample or proof: who agreed to it, and when.
            $table->date('proof_on')->nullable();
            $table->string('proof_by', 100)->nullable();
            $table->bigInteger('price_paisa')->nullable();
            $table->foreignUuid('estimate_id')->nullable()->constrained('press_estimates')->nullOnDelete();
            $table->smallInteger('estimate_option')->nullable();
            $table->foreignUuid('quotation_id')->nullable()->constrained('quotations')->nullOnDelete();
            $table->smallInteger('quotation_line')->nullable();
            // The days of the steps.
            $table->date('started_on')->nullable();
            $table->date('ready_on')->nullable();
            $table->date('delivered_on')->nullable();
            $table->date('cancelled_on')->nullable();
            $table->string('cancel_reason', 200)->nullable();
            $table->uuid('form_key');
            $table->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['business_id', 'serial']);
            $table->unique(['business_id', 'form_key']);
            $table->index(['business_id', 'state', 'due_on']);
            $table->index(['business_id', 'party_id']);
            $table->index('estimate_id');
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement("ALTER TABLE press_jobs ADD CONSTRAINT press_jobs_state_check CHECK (state IN ('planned', 'active', 'ready', 'delivered', 'cancelled'))");
            // One line of a quotation is one job, however often the button is pressed.
            DB::statement("CREATE UNIQUE INDEX press_jobs_quotation_line_once ON press_jobs (quotation_id, quotation_line) WHERE quotation_id IS NOT NULL AND state <> 'cancelled'");
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('press_jobs');
    }
};
