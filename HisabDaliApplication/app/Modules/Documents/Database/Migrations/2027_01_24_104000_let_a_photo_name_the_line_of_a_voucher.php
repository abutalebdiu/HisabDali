<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** M13.17 A receipt belongs to one cost of a settlement, or to the whole of it (null). Added by hand (batch 50). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('documents', function (Blueprint $table) {
            $table->foreignUuid('voucher_line_id')->nullable()->constrained('voucher_lines')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('documents', function (Blueprint $table) {
            $table->dropConstrainedForeignId('voucher_line_id');
        });
    }
};
