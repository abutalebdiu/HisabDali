<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * M42.01 Services and staff of a salon or parlour (batch 26).
 *
 * A service stands on an Item of type service: name, price and "in use or
 * not" are the item's (items.name, name_en, sell_price, status), so POS,
 * price lists, VAT and reports say the same; here is only what the item does
 * not know. A package (bridal) is a service made of other services.
 *
 * A staff member is a party with the role "worker"; employee_id is the
 * employee behind it while M79 is on, membership_id a login without M79.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('salon_services', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('business_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('item_id')->unique()->constrained('items')->cascadeOnDelete();
            // hair, beard, face … and women, men, children, all: the lists are in config('hisabdali.salon').
            $table->string('kind', 20);
            $table->string('for_whom', 10)->default('all');
            $table->unsignedSmallInteger('minutes');
            // The item's price is where it starts ("from ৳500"); the bill says the real one.
            $table->boolean('price_from')->default(false);
            $table->boolean('is_package')->default(false);
            $table->string('note', 200)->nullable();
            $table->unsignedSmallInteger('sort')->default(0);
            $table->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['business_id', 'kind', 'sort']);
        });

        Schema::create('salon_service_parts', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('business_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('package_id')->constrained('salon_services')->cascadeOnDelete();
            $table->foreignUuid('service_id')->constrained('salon_services')->cascadeOnDelete();
            $table->unsignedSmallInteger('sort')->default(0);
            $table->unique(['package_id', 'service_id']);
            $table->index('service_id');
        });

        Schema::create('salon_staff', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('business_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('party_id')->constrained('parties')->cascadeOnDelete();
            $table->foreignUuid('employee_id')->nullable()->unique()->constrained('employees')->nullOnDelete();
            $table->foreignUuid('membership_id')->nullable()->unique()->constrained('memberships')->nullOnDelete();
            $table->string('colour', 7);
            // Does every service; otherwise only those in salon_staff_services.
            $table->boolean('all_services')->default(true);
            // Seven rows (0 = Sunday): {"off", "from", "to", "break_from", "break_to"}; null = the hours of the salon.
            $table->jsonb('hours')->nullable();
            $table->boolean('active')->default(true);
            $table->unsignedSmallInteger('sort')->default(0);
            $table->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['business_id', 'party_id']);
        });

        Schema::create('salon_staff_services', function (Blueprint $table) {
            $table->foreignUuid('staff_id')->constrained('salon_staff')->cascadeOnDelete();
            $table->foreignUuid('service_id')->constrained('salon_services')->cascadeOnDelete();
            $table->primary(['staff_id', 'service_id']);
            $table->index('service_id');
        });

        // Days off written here; approved leave of an employee comes from M79.03 by itself.
        Schema::create('salon_staff_offs', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('business_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('staff_id')->constrained('salon_staff')->cascadeOnDelete();
            $table->date('from_on');
            $table->date('to_on');
            $table->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['staff_id', 'to_on']);
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE salon_services ADD CONSTRAINT salon_services_minutes_check CHECK (minutes BETWEEN 1 AND 1440)');
            DB::statement('ALTER TABLE salon_service_parts ADD CONSTRAINT salon_service_parts_not_itself CHECK (package_id <> service_id)');
            DB::statement('ALTER TABLE salon_staff_offs ADD CONSTRAINT salon_staff_offs_order CHECK (to_on >= from_on)');
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('salon_staff_offs');
        Schema::dropIfExists('salon_staff_services');
        Schema::dropIfExists('salon_staff');
        Schema::dropIfExists('salon_service_parts');
        Schema::dropIfExists('salon_services');
    }
};
