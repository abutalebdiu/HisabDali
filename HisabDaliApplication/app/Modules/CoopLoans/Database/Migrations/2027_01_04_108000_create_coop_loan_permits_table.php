<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * M49.03 The papers that open loans of associations to their members (batch
 * 30). A row without a business is the switch of the whole platform with the
 * legal opinion behind it; a row with one is the paper of that association.
 * Both have to be open. No row = shut, which is how everything starts. A row
 * is never deleted or changed, only shut with a reason, so what was open when
 * and on which paper can always be read. Written by Support\LoanPermits only.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('coop_loan_permits', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('business_id')->nullable()->constrained()->cascadeOnDelete();
            $table->string('kind', 20);
            $table->string('given_by', 150);
            $table->string('number', 80);
            $table->date('issued_on');
            // null = the paper names no end; the admin said so with a tick.
            $table->date('valid_until')->nullable();
            $table->string('checked_by', 120);
            $table->string('words', 2000);
            $table->foreignUuid('opened_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('shut_at')->nullable();
            $table->foreignUuid('shut_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('shut_reason', 500)->nullable();
            $table->timestamps();
            $table->index(['business_id', 'created_at']);
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement("ALTER TABLE coop_loan_permits ADD CONSTRAINT coop_loan_permits_kind_check CHECK ((business_id IS NULL AND kind = 'opinion') OR (business_id IS NOT NULL AND kind IN ('mra', 'cooperative', 'other')))");
            DB::statement('ALTER TABLE coop_loan_permits ADD CONSTRAINT coop_loan_permits_days_check CHECK (valid_until IS NULL OR valid_until >= issued_on)');
            DB::statement('ALTER TABLE coop_loan_permits ADD CONSTRAINT coop_loan_permits_shut_check CHECK ((shut_at IS NULL) = (shut_reason IS NULL))');
            DB::statement('CREATE UNIQUE INDEX coop_loan_permits_platform_unique ON coop_loan_permits ((1)) WHERE business_id IS NULL AND shut_at IS NULL');
            DB::statement('CREATE UNIQUE INDEX coop_loan_permits_open_unique ON coop_loan_permits (business_id) WHERE business_id IS NOT NULL AND shut_at IS NULL');
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('coop_loan_permits');
    }
};
