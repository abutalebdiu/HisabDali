<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * M79.04 What an employee is paid from a certain day on. A new amount is a
 * new row, the old one stays as it was; one that was written by mistake is
 * taken back, never removed. Written only by
 * App\Modules\Payroll\Support\Structures. Added by hand (batch 19).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('pay_structures', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('business_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('employee_id')->constrained('employees')->cascadeOnDelete();
            $table->date('starts_on');
            $table->string('kind', 12);
            // Paisa: for a month (monthly, piece, commission), a day or an hour.
            $table->bigInteger('basic_paisa')->default(0);
            // [{"key": "house"|"medical"|pay_items.id, "name": null|"…", "way": "percent"|"taka", "value": hundredths of a percent or paisa}, …]
            $table->jsonb('allowances')->default('[]');
            // [{"id": pay_items.id, "name": "…", "unit": "…", "rate_paisa": …}, …]
            $table->jsonb('pieces')->default('[]');
            $table->string('over_way', 8)->default('none');
            // Hundredths: 200 = twice the hour of the basic pay.
            $table->unsignedSmallInteger('over_times')->default(0);
            $table->bigInteger('over_paisa')->default(0);
            // sales = percent of what they sold themselves, hand = the amount is typed each month.
            $table->string('commission_from', 8)->default('hand');
            $table->unsignedSmallInteger('commission_bp')->default(0);
            // How a day away is priced; empty = the rule of the business.
            $table->string('absence_by', 10)->nullable();
            $table->string('note', 200)->nullable();
            $table->timestamp('taken_back_at')->nullable();
            $table->foreignUuid('taken_back_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('taken_back_reason', 200)->nullable();
            $table->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['business_id', 'employee_id', 'starts_on']);
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement('CREATE UNIQUE INDEX pay_structures_one_start ON pay_structures (employee_id, starts_on) WHERE taken_back_at IS NULL');
            DB::statement("ALTER TABLE pay_structures ADD CONSTRAINT pay_structures_kind_check CHECK (kind IN ('monthly', 'daily', 'hourly', 'piece', 'commission'))");
            DB::statement("ALTER TABLE pay_structures ADD CONSTRAINT pay_structures_ways_check CHECK (over_way IN ('none', 'times', 'fixed') AND commission_from IN ('sales', 'hand') AND (absence_by IS NULL OR absence_by IN ('calendar', 'thirty', 'working', 'none')))");
            DB::statement('ALTER TABLE pay_structures ADD CONSTRAINT pay_structures_amounts_check CHECK (basic_paisa >= 0 AND over_paisa >= 0 AND commission_bp <= 10000)');
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('pay_structures');
    }
};
