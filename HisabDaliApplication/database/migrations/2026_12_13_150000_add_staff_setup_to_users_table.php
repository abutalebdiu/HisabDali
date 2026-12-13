<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * M02.02 Staff without SMS (build note BN-08): an owner may make an account
 * for a new staff member with a temporary password given in person.
 * must_change_password makes that person pick their own password at first
 * log in; added_by says which owner made the account, so a later sign-up
 * on the same number (once it is verified) can take it over.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->boolean('must_change_password')->default(false)->after('password');
            $table->foreignUuid('added_by')->nullable()->after('must_change_password')->constrained('users')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropConstrainedForeignId('added_by');
            $table->dropColumn('must_change_password');
        });
    }
};
