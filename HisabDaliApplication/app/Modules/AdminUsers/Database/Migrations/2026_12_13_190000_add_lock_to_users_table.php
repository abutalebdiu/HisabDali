<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * M24.02 Lock an account (PG-D04): when it was locked and why, shown on the
 * admin's user page. users.status already holds active / locked / deleted
 * (M01.02); who locked it is in the audit log (admin.user.locked).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->timestamp('locked_at')->nullable()->after('status');
            $table->string('locked_reason', 250)->nullable()->after('locked_at');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn(['locked_at', 'locked_reason']);
        });
    }
};
