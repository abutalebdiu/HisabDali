<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * M63.02 Warranties of what was sold and the work with them, written by hand
 * (batch 38). A warranty is made with the sale and keeps the terms of that
 * day; a thing of a customer is never in the stock or the books.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('warranties', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('business_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('voucher_id')->constrained('vouchers')->cascadeOnDelete();
            $table->foreignUuid('voucher_line_id')->constrained('voucher_lines')->cascadeOnDelete();
            $table->foreignUuid('item_id')->constrained('items')->cascadeOnDelete();
            $table->foreignUuid('serial_unit_id')->nullable()->constrained('serial_units')->nullOnDelete();
            $table->decimal('qty', 15, 3)->default(1);
            $table->decimal('qty_back', 15, 3)->default(0);
            $table->string('given_by', 10);
            $table->foreignUuid('service_center_id')->nullable()->constrained('service_centers')->nullOnDelete();
            $table->date('starts_on');
            $table->date('ends_on');
            $table->date('replace_until')->nullable();
            $table->text('words')->nullable();
            $table->string('state', 10)->default('active');
            $table->string('note', 250)->nullable();
            $table->timestamps();
            $table->index(['business_id', 'ends_on']);
            $table->index('voucher_id');
        });
        // One for each piece of a line; a line without numbers has one for all of it.
        DB::statement('CREATE UNIQUE INDEX warranties_unit_unique ON warranties (voucher_line_id, serial_unit_id) WHERE serial_unit_id IS NOT NULL');
        DB::statement('CREATE UNIQUE INDEX warranties_line_unique ON warranties (voucher_line_id) WHERE serial_unit_id IS NULL');

        Schema::create('warranty_claims', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('business_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('no');
            $table->uuid('form_key')->nullable();
            $table->foreignUuid('warranty_id')->nullable()->constrained('warranties')->nullOnDelete();
            $table->foreignUuid('serial_unit_id')->nullable()->constrained('serial_units')->nullOnDelete();
            $table->foreignUuid('item_id')->nullable()->constrained('items')->nullOnDelete();
            $table->foreignUuid('party_id')->nullable()->constrained('parties')->nullOnDelete();
            $table->string('thing', 160);
            $table->string('brand', 60)->nullable();
            $table->string('number', 40)->nullable();
            $table->string('fault', 500);
            $table->boolean('has_slip')->default(false);
            $table->string('state', 10)->default('here');
            $table->date('came_on');
            $table->foreignUuid('service_center_id')->nullable()->constrained('service_centers')->nullOnDelete();
            $table->date('sent_on')->nullable();
            $table->string('job_no', 60)->nullable();
            $table->date('back_on')->nullable();
            $table->string('result', 12)->nullable();
            $table->string('result_note', 500)->nullable();
            $table->string('new_number', 40)->nullable();
            $table->date('handed_on')->nullable();
            $table->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['business_id', 'no']);
            $table->unique(['business_id', 'form_key']);
            $table->index(['business_id', 'state', 'sent_on']);
        });
        // One thing is taken in once at a time.
        DB::statement("CREATE UNIQUE INDEX warranty_claims_open_unique ON warranty_claims (serial_unit_id) WHERE serial_unit_id IS NOT NULL AND state <> 'done'");

        if (DB::getDriverName() === 'pgsql') {
            DB::statement("ALTER TABLE warranties ADD CONSTRAINT warranties_state_check CHECK (state IN ('active', 'void'))");
            DB::statement("ALTER TABLE warranty_claims ADD CONSTRAINT warranty_claims_state_check CHECK (state IN ('here', 'sent', 'back', 'done'))");
            DB::statement("ALTER TABLE warranty_claims ADD CONSTRAINT warranty_claims_result_check CHECK (result IS NULL OR result IN ('repaired', 'replaced', 'refused', 'shop_new'))");
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('warranty_claims');
        Schema::dropIfExists('warranties');
    }
};
