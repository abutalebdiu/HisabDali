<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Batch 27: a use of a package that a sale return put back into it knows that return (SalonBills\Support\PackageReturns). Added by hand. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('salon_package_uses', function (Blueprint $table) {
            $table->foreignUuid('return_voucher_id')->nullable()->index()->constrained('vouchers')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('salon_package_uses', fn (Blueprint $table) => $table->dropConstrainedForeignId('return_voucher_id'));
    }
};
