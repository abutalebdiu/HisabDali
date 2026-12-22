<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * M34.02 Expiry of documents (expires_on is there since M34.01). Added by
 * hand (batch 11):
 *
 *  - renews_id, renewed_at: a renewed paper is a new row that points to the
 *    old one; the old row stays as history with renewed_at set and is no
 *    longer reminded or shown as ended;
 *  - page_of_id: when several files of one paper are added at once, the
 *    first is the paper and the others are its pages, so one paper is
 *    reminded once;
 *  - expiry_watch: false = "don't remind me about this one".
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('documents', function (Blueprint $table) {
            $table->foreignUuid('renews_id')->nullable()->constrained('documents')->nullOnDelete();
            $table->timestamp('renewed_at')->nullable();
            $table->foreignUuid('page_of_id')->nullable()->constrained('documents')->nullOnDelete();
            $table->boolean('expiry_watch')->default(true);

            $table->index(['business_id', 'status', 'expires_on']);
        });
    }

    public function down(): void
    {
        Schema::table('documents', function (Blueprint $table) {
            $table->dropIndex(['business_id', 'status', 'expires_on']);
            $table->dropConstrainedForeignId('renews_id');
            $table->dropConstrainedForeignId('page_of_id');
            $table->dropColumn(['renewed_at', 'expiry_watch']);
        });
    }
};
