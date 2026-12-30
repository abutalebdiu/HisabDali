<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * M24.04 (batch 49): whether a new version needs everybody's agreement anew
 * (BR-M24.04-03), and which lawyer looked at a version and on which day, as
 * the admin typed it. The versions there are keep asking, as before. Added by hand.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('policy_documents', function (Blueprint $table) {
            $table->boolean('requires_reconsent')->default(true);
            $table->string('lawyer_name', 120)->nullable();
            $table->date('lawyer_on')->nullable();
            $table->foreignUuid('lawyer_noted_by')->nullable()->constrained('users')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('policy_documents', function (Blueprint $table) {
            $table->dropConstrainedForeignId('lawyer_noted_by');
            $table->dropColumn(['requires_reconsent', 'lawyer_name', 'lawyer_on']);
        });
    }
};
