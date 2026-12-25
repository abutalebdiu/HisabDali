<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * M55.06 Repairs of a landlord's houses (batch 34). What is wrong and the sum
 * asked from a tenant are encrypted together in data_enc. What a repair cost
 * is in the books: rent_repair_costs only says which expense voucher belongs
 * to which repair. Pictures lie encrypted on the private disk. Made with "php
 * artisan hisab:crud rent_repairs", then edited by hand; written by
 * App\Modules\RentRepairs only.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('rent_repairs', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('business_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('house_id')->constrained('rent_houses', 'asset_id')->cascadeOnDelete();
            // null = the whole house: stairs, roof, tank.
            $table->foreignUuid('unit_id')->nullable()->constrained('rent_units', 'asset_id')->cascadeOnDelete();
            $table->string('kind', 10)->default('water');
            $table->date('asked_on');
            $table->string('state', 10)->default('open');
            $table->date('done_on')->nullable();
            // Who bears the cost in the end; the landlord pays the workman in both cases.
            $table->string('payer', 10)->default('owner');
            $table->foreignUuid('tenancy_id')->nullable()->constrained('rent_tenancies')->nullOnDelete();
            // The bill of the tenant (rent_bills, M55.03) it stands on; no foreign key, that part gives it free itself.
            $table->uuid('rent_bill_id')->nullable()->index();
            // Encrypted: words (what is wrong), tenant_paisa (what is asked from the tenant, when it is not the whole cost).
            $table->text('data_enc')->nullable();
            $table->uuid('form_key')->nullable();
            $table->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['business_id', 'state', 'asked_on']);
            $table->index('tenancy_id');
            $table->unique(['business_id', 'form_key']);
        });

        Schema::create('rent_repair_costs', function (Blueprint $table) {
            // An entry belongs to one repair at most.
            $table->foreignUuid('voucher_id')->primary()->constrained()->cascadeOnDelete();
            $table->foreignUuid('business_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('repair_id')->constrained('rent_repairs')->cascadeOnDelete();
            $table->timestamp('created_at')->nullable();
            $table->index('repair_id');
        });

        Schema::create('rent_repair_photos', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('business_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('repair_id')->constrained('rent_repairs')->cascadeOnDelete();
            // before, after
            $table->string('kind', 10)->default('before');
            $table->string('path', 200);
            $table->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('created_at')->nullable();
            $table->index('repair_id');
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement("ALTER TABLE rent_repairs ADD CONSTRAINT rent_repairs_check CHECK (kind IN ('water', 'power', 'paint', 'door', 'roof', 'lift', 'clean', 'other') AND state IN ('open', 'running', 'done') AND payer IN ('owner', 'tenant') AND (payer = 'tenant' OR rent_bill_id IS NULL) AND (done_on IS NULL OR done_on >= asked_on))");
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('rent_repair_photos');
        Schema::dropIfExists('rent_repair_costs');
        Schema::dropIfExists('rent_repairs');
    }
};
