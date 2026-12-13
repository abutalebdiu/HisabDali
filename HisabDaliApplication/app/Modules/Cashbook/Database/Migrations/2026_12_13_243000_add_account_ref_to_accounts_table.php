<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * M13.02 The account or wallet number of a payment account (SRS R1 Part 4b
 * M13.02 field "number", FR-M13.02-03): stored encrypted, with its last 4
 * digits apart for lists. Written by hand (an added column, not a CRUD
 * table). The Cashbook module only adds the two columns; the accounts
 * table itself belongs to the Ledger (M13.01).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('accounts', function (Blueprint $table) {
            // Laravel Crypt::encryptString of the digits (M26.01 stand-in: the app key).
            $table->text('account_ref_enc')->nullable();
            $table->string('account_ref_last4', 4)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('accounts', function (Blueprint $table) {
            $table->dropColumn(['account_ref_enc', 'account_ref_last4']);
        });
    }
};
