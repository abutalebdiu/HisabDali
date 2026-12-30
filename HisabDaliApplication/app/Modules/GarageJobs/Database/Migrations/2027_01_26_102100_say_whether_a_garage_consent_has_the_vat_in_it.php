<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * M84.02 The sum a customer agrees to is the one he pays, VAT with it. What
 * was agreed before stood for the lines without VAT and stays so (false).
 * Added by hand (batch 51).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('garage_job_consents', fn (Blueprint $table) => $table->boolean('with_vat')->default(false));
    }

    public function down(): void
    {
        Schema::table('garage_job_consents', fn (Blueprint $table) => $table->dropColumn('with_vat'));
    }
};
