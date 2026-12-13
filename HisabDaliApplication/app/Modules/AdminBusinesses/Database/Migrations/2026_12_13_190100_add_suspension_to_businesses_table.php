<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * M24.02 Suspend a business (PG-D05): when and why, shown on the admin's
 * business page. businesses.status already holds active / suspended /
 * closed (M02.01); who suspended it is in the audit log
 * (admin.business.suspended). The trial is not a status: it is worked out
 * from trial_ends_on.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('businesses', function (Blueprint $table) {
            $table->timestamp('suspended_at')->nullable()->after('status');
            $table->string('suspended_reason', 250)->nullable()->after('suspended_at');
        });
    }

    public function down(): void
    {
        Schema::table('businesses', function (Blueprint $table) {
            $table->dropColumn(['suspended_at', 'suspended_reason']);
        });
    }
};
