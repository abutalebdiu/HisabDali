<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * M51.01, M51.02 What a club, NGO or trust is given (batch 31). club_gifts:
 * one row beside one voucher club_gift: the kind, the grant it belongs to,
 * whether the paper says the name, and for money from abroad who and where it
 * came from and the approval of the project, as they were on that day. Sum,
 * day, giver and project are the voucher's, and only there. club_things:
 * gifts that are not money (rice, blankets, books), in no account. Written by
 * App\Modules\ClubGifts\Support\Gifts and Things only.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('club_gifts', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('business_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('voucher_id')->unique()->constrained('vouchers')->restrictOnDelete();
            $table->string('kind', 20);
            $table->foreignUuid('grant_id')->nullable()->constrained('club_grants')->restrictOnDelete();
            $table->boolean('hide_name')->default(false);
            $this->fromAbroad($table);
            // Many members written on one collecting sheet.
            $table->uuid('sheet_key')->nullable();
            $table->uuid('form_key')->nullable();
            $table->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['business_id', 'form_key']);
            $table->index(['business_id', 'kind']);
            $table->index(['business_id', 'sheet_key']);
            $table->index('grant_id');
        });

        Schema::create('club_things', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('business_id')->constrained()->cascadeOnDelete();
            $table->integer('number');
            $table->foreignUuid('party_id')->nullable()->constrained('parties')->nullOnDelete();
            $table->foreignUuid('operation_id')->nullable()->constrained('operations')->nullOnDelete();
            $table->boolean('hide_name')->default(false);
            $table->date('got_on');
            $table->string('what', 120);
            $table->string('how_much', 80)->nullable();
            $table->string('worth_words', 80)->nullable();
            $table->string('note', 200)->nullable();
            $this->fromAbroad($table);
            $table->timestamp('cancelled_at')->nullable();
            $table->string('cancel_reason', 200)->nullable();
            $table->uuid('form_key')->nullable();
            $table->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['business_id', 'number']);
            $table->unique(['business_id', 'form_key']);
            $table->index(['business_id', 'got_on']);
            $table->index('operation_id');
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement("ALTER TABLE club_gifts ADD CONSTRAINT club_gifts_kind_check CHECK (kind IN ('donation', 'subscription', 'admission', 'grant', 'foreign'))");
            DB::statement("ALTER TABLE club_gifts ADD CONSTRAINT club_gifts_foreign_check CHECK ((kind = 'foreign') = (foreign_from IS NOT NULL) AND (foreign_from IS NULL OR (foreign_country IS NOT NULL AND approval_no IS NOT NULL AND approval_on IS NOT NULL)))");
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('club_things');
        Schema::dropIfExists('club_gifts');
    }

    private function fromAbroad(Blueprint $table): void
    {
        $table->string('foreign_from', 20)->nullable();
        $table->string('foreign_country', 60)->nullable();
        $table->string('approval_no', 80)->nullable();
        $table->date('approval_on')->nullable();
    }
};
