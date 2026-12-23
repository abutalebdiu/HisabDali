<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * M42.04 Commission of the staff of a salon (batch 26).
 *
 * salon_commission_rules: from which day on who gets what for which service;
 *   a new figure is a new row, one written by mistake is taken back.
 * salon_commission_months: a month that was closed; opened again it stays as
 *   a row, its figures are worked out anew.
 * salon_commission_sheets and _lines: the frozen figures of one person in a
 *   closed month and what they are made of.
 * salon_commission_changes: what is added or taken off by hand before closing.
 * salon_commission_payments: money given; the voucher says whether it stands.
 *
 * Written only by App\Modules\SalonCommission\Support\{Rules, Months, Payments}.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('salon_commission_rules', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('business_id')->constrained()->cascadeOnDelete();
            $table->date('starts_on');
            // service, kind (hair, face …), all services, goods sold
            $table->string('scope', 8);
            $table->foreignUuid('service_id')->nullable()->constrained('salon_services')->cascadeOnDelete();
            $table->string('kind', 20)->nullable();
            // Empty = everybody.
            $table->foreignUuid('staff_id')->nullable()->constrained('salon_staff')->cascadeOnDelete();
            // percent: hundredths of a percent; fixed: paisa for each service. 0 = from this day on nothing.
            $table->string('way', 8);
            $table->bigInteger('value');
            $table->timestamp('taken_back_at')->nullable();
            $table->foreignUuid('taken_back_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['business_id', 'starts_on']);
        });

        Schema::create('salon_commission_months', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('business_id')->constrained()->cascadeOnDelete();
            $table->char('month', 7);
            $table->string('state', 8)->default('closed');
            $table->foreignUuid('closed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignUuid('opened_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('opened_at')->nullable();
            $table->string('open_reason', 250)->nullable();
            $table->timestamps();
            $table->index(['business_id', 'month']);
        });

        Schema::create('salon_commission_sheets', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('business_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('month_id')->constrained('salon_commission_months')->cascadeOnDelete();
            $table->char('month', 7);
            $table->foreignUuid('staff_id')->constrained('salon_staff');
            $table->foreignUuid('party_id')->constrained('parties');
            $table->foreignUuid('employee_id')->nullable()->constrained('employees')->nullOnDelete();
            $table->string('name', 100);
            // here = owed by a voucher of its own; salary = goes with the pay of the month (M79).
            $table->string('by', 8);
            $table->bigInteger('services_paisa')->default(0);
            $table->bigInteger('goods_paisa')->default(0);
            $table->bigInteger('back_paisa')->default(0);
            $table->bigInteger('changes_paisa')->default(0);
            // Below zero in an earlier month and paid with the salary: taken off here.
            $table->bigInteger('carried_paisa')->default(0);
            $table->bigInteger('total_paisa')->default(0);
            $table->foreignUuid('voucher_id')->nullable()->constrained('vouchers')->nullOnDelete();
            $table->timestamps();
            $table->unique(['month_id', 'staff_id']);
            $table->index(['business_id', 'staff_id', 'month']);
            $table->index(['employee_id', 'month']);
        });

        Schema::create('salon_commission_lines', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('business_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('sheet_id')->constrained('salon_commission_sheets')->cascadeOnDelete();
            // bill = of this month, late = of an earlier month that was closed before the line had a name on it, back = a bill of a closed month that was taken back
            $table->string('kind', 6);
            $table->foreignUuid('salon_bill_id')->constrained('salon_bills')->cascadeOnDelete();
            $table->foreignUuid('salon_bill_line_id')->constrained('salon_bill_lines')->cascadeOnDelete();
            $table->date('day');
            $table->string('bill_number', 40)->nullable();
            $table->string('what', 160);
            $table->boolean('goods')->default(false);
            // What had not come back when the month was closed; of a minus: what came back since.
            $table->decimal('qty', 14, 3);
            $table->bigInteger('net_paisa');
            // [{"rule": id, "scope", "way", "value", "net", "amount", "name": part of a package or null}, …]
            $table->jsonb('rules')->default('[]');
            $table->bigInteger('amount_paisa');
            $table->timestamp('created_at')->nullable();
            $table->index(['salon_bill_line_id', 'kind']);
            $table->index('sheet_id');
        });

        Schema::create('salon_commission_changes', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('business_id')->constrained()->cascadeOnDelete();
            $table->char('month', 7);
            $table->foreignUuid('staff_id')->constrained('salon_staff')->cascadeOnDelete();
            // More (above zero) or less (below zero).
            $table->bigInteger('amount_paisa');
            $table->string('reason', 200);
            $table->uuid('form_key');
            $table->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('removed_at')->nullable();
            $table->foreignUuid('removed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['business_id', 'form_key']);
            $table->index(['business_id', 'month', 'staff_id']);
        });

        Schema::create('salon_commission_payments', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('business_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('staff_id')->constrained('salon_staff');
            $table->foreignUuid('party_id')->constrained('parties');
            $table->foreignUuid('voucher_id')->unique()->constrained('vouchers')->cascadeOnDelete();
            $table->bigInteger('amount_paisa');
            $table->date('paid_on');
            $table->uuid('form_key');
            $table->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['business_id', 'form_key']);
            $table->index(['staff_id', 'paid_on']);
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement("ALTER TABLE salon_commission_rules ADD CONSTRAINT salon_commission_rules_check CHECK (value >= 0 AND way IN ('percent', 'fixed') AND (way <> 'percent' OR value <= 10000) AND (scope <> 'goods' OR way = 'percent')
                AND ((scope = 'service' AND service_id IS NOT NULL AND kind IS NULL) OR (scope = 'kind' AND kind IS NOT NULL AND service_id IS NULL) OR (scope IN ('all', 'goods') AND service_id IS NULL AND kind IS NULL)))");
            DB::statement("CREATE UNIQUE INDEX salon_commission_rules_one ON salon_commission_rules (business_id, scope, coalesce(service_id::text, kind, ''), coalesce(staff_id::text, ''), starts_on) WHERE taken_back_at IS NULL");
            DB::statement("ALTER TABLE salon_commission_months ADD CONSTRAINT salon_commission_months_check CHECK (state IN ('closed', 'opened') AND month ~ '^20[0-9]{2}-(0[1-9]|1[0-2])$')");
            DB::statement("CREATE UNIQUE INDEX salon_commission_months_one ON salon_commission_months (business_id, month) WHERE state = 'closed'");
            DB::statement("ALTER TABLE salon_commission_sheets ADD CONSTRAINT salon_commission_sheets_check CHECK (by IN ('here', 'salary') AND (by = 'here' OR voucher_id IS NULL) AND total_paisa = services_paisa + goods_paisa - back_paisa + changes_paisa - carried_paisa)");
            DB::statement("ALTER TABLE salon_commission_lines ADD CONSTRAINT salon_commission_lines_check CHECK (kind IN ('bill', 'late', 'back'))");
            // A line of a bill counts once; what came back of it may be more than one line (goods).
            DB::statement("CREATE UNIQUE INDEX salon_commission_lines_once ON salon_commission_lines (salon_bill_line_id) WHERE kind IN ('bill', 'late')");
            DB::statement('ALTER TABLE salon_commission_changes ADD CONSTRAINT salon_commission_changes_check CHECK (amount_paisa <> 0)');
            DB::statement('ALTER TABLE salon_commission_payments ADD CONSTRAINT salon_commission_payments_check CHECK (amount_paisa > 0)');
        }
    }

    public function down(): void
    {
        foreach (['payments', 'changes', 'lines', 'sheets', 'months', 'rules'] as $table) {
            Schema::dropIfExists('salon_commission_'.$table);
        }
    }
};
