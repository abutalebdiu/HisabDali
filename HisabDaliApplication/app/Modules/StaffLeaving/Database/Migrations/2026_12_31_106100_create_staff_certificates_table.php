<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * M79.11 Papers a business gives to somebody who works or worked there:
 * experience, still working, nothing owed. A draft can be changed; once
 * given out it keeps its words (texts). Written only by
 * App\Modules\StaffLeaving\Support\Certificates. Added by hand (batch 26).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('staff_certificates', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('business_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('employee_id')->constrained('employees');
            // EC-0001 in this business.
            $table->string('number', 20);
            $table->string('kind', 10);
            $table->string('language', 2);
            $table->string('state', 10)->default('draft');
            // As printed.
            $table->string('name', 100);
            $table->string('post', 80)->nullable();
            $table->date('from_day');
            $table->date('to_day')->nullable();
            $table->string('work', 300)->nullable();
            // One of the neutral sentences (lang staff_certificates.conduct), or none.
            $table->string('conduct', 20)->nullable();
            $table->string('signer_name', 100)->nullable();
            $table->string('signer_post', 80)->nullable();
            // The words and the head as they were given out.
            $table->jsonb('texts')->default('{}');
            $table->date('given_on')->nullable();
            foreach (['created', 'given', 'cancelled'] as $who) {
                $table->foreignUuid($who.'_by')->nullable()->constrained('users')->nullOnDelete();
            }
            $table->timestamp('cancelled_at')->nullable();
            $table->string('cancel_reason', 200)->nullable();
            $table->timestamps();

            $table->unique(['business_id', 'number']);
            $table->index(['business_id', 'state', 'created_at']);
            $table->index('employee_id');
        });

        DB::statement("ALTER TABLE staff_certificates ADD CONSTRAINT staff_certificates_check CHECK (kind IN ('experience', 'working', 'no_dues') AND language IN ('bn', 'en') AND state IN ('draft', 'given', 'cancelled') AND (to_day IS NULL OR from_day <= to_day) AND (state <> 'given' OR given_on IS NOT NULL))");
    }

    public function down(): void
    {
        Schema::dropIfExists('staff_certificates');
    }
};
