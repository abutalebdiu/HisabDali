<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * M38.06 The business lets one driver see the own account (driver_views), and
 * what a driver wrote because the account does not match (driver_notes).
 * Written only by App\Modules\DriverLedger\Support\DriverViews and
 * DriverNotes. Who the driver is as an account is never kept here: that is
 * the party link (M10.03, party_links) both sides agreed to. Added by hand
 * (batch 24).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('driver_views', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('business_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('driver_id')->constrained('drivers')->cascadeOnDelete();
            $table->foreignUuid('party_id')->constrained('parties')->cascadeOnDelete();
            // The agreement this view stands on; without it nobody sees anything.
            $table->foreignUuid('party_link_id')->nullable()->constrained('party_links')->nullOnDelete();
            // The link was asked for only because of this view, so it ends with it.
            $table->boolean('made_link')->default(false);
            // The driver was told once that it is open.
            $table->timestamp('told_at')->nullable();
            $table->foreignUuid('opened_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('closed_at')->nullable();
            $table->foreignUuid('closed_by')->nullable()->constrained('users')->nullOnDelete();
            // business, driver, left, number, no_answer, not_him, ended, gone
            $table->string('closed_why', 12)->nullable();
            $table->timestamps();

            $table->index(['business_id', 'driver_id', 'created_at']);
            $table->index('party_link_id');
        });

        Schema::create('driver_notes', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('business_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('driver_view_id')->constrained('driver_views')->cascadeOnDelete();
            $table->foreignUuid('driver_id')->constrained('drivers')->cascadeOnDelete();
            $table->foreignUuid('user_id')->nullable()->constrained('users')->nullOnDelete();
            // The day that does not match.
            $table->date('day');
            $table->string('body', 300);
            $table->string('state', 10)->default('open');
            $table->string('answer', 300)->nullable();
            $table->foreignUuid('answered_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('answered_at')->nullable();
            // business, driver
            $table->string('closed_side', 10)->nullable();
            $table->timestamp('closed_at')->nullable();
            $table->uuid('form_key');
            $table->timestamps();

            $table->unique(['driver_view_id', 'form_key']);
            $table->index(['business_id', 'state', 'created_at']);
            $table->index(['driver_id', 'created_at']);
        });

        if (DB::getDriverName() === 'pgsql') {
            // One opening at a time for a driver.
            DB::statement('CREATE UNIQUE INDEX driver_views_one_open ON driver_views (driver_id) WHERE closed_at IS NULL');
            DB::statement("ALTER TABLE driver_notes ADD CONSTRAINT driver_notes_state_check CHECK (state IN ('open', 'answered', 'closed'))");
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('driver_notes');
        Schema::dropIfExists('driver_views');
    }
};
