<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * M10.03 user_hash: the lookup hash of the account's number the business last said yes to, when that is another one
 * than the number the link was made at (mobile_hash). Empty = the same number. Added by hand (batch 26).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('party_links', function (Blueprint $table) {
            $table->char('user_hash', 64)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('party_links', function (Blueprint $table) {
            $table->dropColumn('user_hash');
        });
    }
};
