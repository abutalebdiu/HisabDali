<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * M24.05 Every step of a seller application or licence, with its reason:
 * sent, approved, more details asked, not accepted, suspended, restored,
 * expired, revoked. Rows are only added, never changed or deleted
 * (App\Modules\Sellers\Models\SellerDecision). Added by hand.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('seller_decisions', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('business_id')->constrained()->cascadeOnDelete();
            $table->string('subject_type', 20);
            $table->uuid('subject_id');
            $table->string('action', 20);
            $table->string('from_status', 20)->nullable();
            $table->string('to_status', 20);
            $table->string('reason', 500)->nullable();
            $table->string('actor_type', 10)->default('user');
            $table->foreignUuid('actor_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('created_at')->nullable();

            $table->index(['subject_type', 'subject_id', 'created_at']);
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement("ALTER TABLE seller_decisions ADD CONSTRAINT seller_decisions_subject_check CHECK (subject_type IN ('profile', 'licence'))");
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('seller_decisions');
    }
};
