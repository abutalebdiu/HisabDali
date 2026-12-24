<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * M51.02 Money from abroad (batch 31). club_foreign_checks: the legal opinion
 * a super admin has written down, which opens foreign grants for the whole
 * platform; no open row = shut for everybody, which is how it starts.
 * club_foreign_papers: the registration of one club at the NGO Affairs Bureau
 * and the one bank account it takes such money into. Rows of both are never
 * changed, only ended by a newer one or shut with a reason. Written by
 * App\Modules\ClubGifts\Support\ForeignChecks and ForeignPapers only.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('club_foreign_checks', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('given_by', 150);
            $table->string('number', 80);
            $table->date('issued_on');
            $table->string('words', 2000);
            $table->foreignUuid('opened_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('shut_at')->nullable();
            $table->foreignUuid('shut_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('shut_reason', 500)->nullable();
            $table->timestamps();
        });

        Schema::create('club_foreign_papers', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('business_id')->constrained()->cascadeOnDelete();
            $table->string('number', 80);
            $table->date('registered_on');
            $table->date('valid_until');
            $table->foreignUuid('account_id')->constrained('accounts')->restrictOnDelete();
            $table->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('ended_at')->nullable();
            $table->foreignUuid('ended_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['business_id', 'created_at']);
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE club_foreign_checks ADD CONSTRAINT club_foreign_checks_shut_check CHECK ((shut_at IS NULL) = (shut_reason IS NULL))');
            DB::statement('CREATE UNIQUE INDEX club_foreign_checks_open_unique ON club_foreign_checks ((1)) WHERE shut_at IS NULL');
            DB::statement('ALTER TABLE club_foreign_papers ADD CONSTRAINT club_foreign_papers_days_check CHECK (valid_until > registered_on)');
            DB::statement('CREATE UNIQUE INDEX club_foreign_papers_open_unique ON club_foreign_papers (business_id) WHERE ended_at IS NULL');
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('club_foreign_papers');
        Schema::dropIfExists('club_foreign_checks');
    }
};
