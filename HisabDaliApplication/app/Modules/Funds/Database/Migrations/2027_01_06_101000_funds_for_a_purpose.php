<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * M51.04 A fund of a club may stand for one purpose (kind "purpose"): what
 * the money is for, who gave it on wish, and until when it is to be spent.
 * The terms of a grant may name the fund its money goes to. Added by hand
 * (batch 32).
 */
return new class extends Migration
{
    public function up(): void
    {
        $this->allow("'building', 'zakat', 'orphan', 'reserve', 'purpose', 'other'");

        Schema::table('funds', function (Blueprint $table) {
            $table->string('what_for', 500)->nullable();
            $table->foreignUuid('donor_id')->nullable()->constrained('parties')->nullOnDelete();
            $table->date('until_on')->nullable();
        });

        Schema::table('club_grants', function (Blueprint $table) {
            $table->foreignUuid('fund_id')->nullable()->constrained('funds')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('club_grants', fn (Blueprint $table) => $table->dropConstrainedForeignId('fund_id'));
        Schema::table('funds', function (Blueprint $table) {
            $table->dropConstrainedForeignId('donor_id');
            $table->dropColumn(['what_for', 'until_on']);
        });
        DB::table('funds')->where('kind', 'purpose')->update(['kind' => 'other']);
        $this->allow("'building', 'zakat', 'orphan', 'reserve', 'other'");
    }

    private function allow(string $kinds): void
    {
        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE funds DROP CONSTRAINT IF EXISTS funds_kind_check');
            DB::statement("ALTER TABLE funds ADD CONSTRAINT funds_kind_check CHECK (kind IN ({$kinds}))");
        }
    }
};
