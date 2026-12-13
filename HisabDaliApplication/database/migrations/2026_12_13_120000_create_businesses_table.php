<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * M02.01 Businesses and the modules each one has switched on (M31.03).
 * One user can own several businesses; each keeps its own books.
 * The area comes from the owner's sign-up address unless changed (M03.10).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('businesses', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('owner_id')->constrained('users')->restrictOnDelete();
            $table->string('name', 100);
            // A business type code from the website list (retail, farm, ...). Never changes (FR-M02.01-06).
            $table->string('type', 30);
            $table->string('district', 30);
            $table->string('upazila', 60);
            $table->string('address', 250)->nullable();
            $table->decimal('lat', 9, 6)->nullable();
            $table->decimal('lng', 9, 6)->nullable();
            // active, suspended (admin, M24.02) or closed.
            $table->string('status', 20)->default('active');
            $table->date('trial_ends_on')->nullable();
            $table->timestamps();

            $table->index(['owner_id', 'status']);
        });

        Schema::create('business_modules', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('business_id')->constrained()->cascadeOnDelete();
            // Plan module code, for example M12 or M79.
            $table->string('module', 10);
            $table->boolean('enabled')->default(true);
            $table->timestamps();

            $table->unique(['business_id', 'module']);
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement("ALTER TABLE businesses ADD CONSTRAINT businesses_status_check CHECK (status IN ('active', 'suspended', 'closed'))");
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('business_modules');
        Schema::dropIfExists('businesses');
    }
};
