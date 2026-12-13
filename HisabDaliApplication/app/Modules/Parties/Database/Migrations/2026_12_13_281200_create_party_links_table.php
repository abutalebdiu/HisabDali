<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * M10.03 Link a party to a platform account (SRS R1 Part 4a M10.03).
 * Added by hand (batch 8).
 *
 *  - party_links: one request and, when both sides agree, the link. The
 *    party's number travels only as its lookup hash (HMAC of the
 *    normalised number, AccountSecurity\Support\Mobile::hash), so the
 *    business never learns whether an account exists (FR-M10.03-02).
 *    status pending → accepted → linked → ended; refused, expired and
 *    cancelled end a request (BR-M10.03-01). party_id is nulled when the
 *    party is deleted; the daily job then ends the link ("party_erased").
 *  - One open request or link per party (pending, accepted, linked) and
 *    one linked party per account in a business (FR-M10.03-05) are partial
 *    unique indexes on PostgreSQL.
 *  - parties.linked_user_id: the account a linked party belongs to
 *    (AccountDeletion and DataExports already read it when it exists).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('party_links', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('business_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('party_id')->nullable()->constrained('parties')->nullOnDelete();
            $table->char('mobile_hash', 64);
            $table->string('status', 12)->default('pending');
            $table->boolean('allow_statement')->default(true);
            $table->foreignUuid('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('expires_at');
            $table->timestamp('decided_at')->nullable();
            $table->timestamp('linked_at')->nullable();
            $table->timestamp('ended_at')->nullable();
            $table->string('end_reason', 40)->nullable();
            $table->timestamp('statement_viewed_at')->nullable();
            $table->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignUuid('decided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['business_id', 'party_id', 'status']);
            $table->index(['business_id', 'created_at']);
            $table->index(['mobile_hash', 'status']);
            $table->index(['user_id', 'status']);
            $table->index(['status', 'expires_at']);
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement("ALTER TABLE party_links ADD CONSTRAINT party_links_status_check CHECK (status IN ('pending', 'accepted', 'refused', 'expired', 'cancelled', 'linked', 'ended'))");
            DB::statement("CREATE UNIQUE INDEX party_links_open_per_party ON party_links (party_id) WHERE status IN ('pending', 'accepted', 'linked')");
            DB::statement("CREATE UNIQUE INDEX party_links_user_per_business ON party_links (business_id, user_id) WHERE status = 'linked'");
        }

        if (! Schema::hasColumn('parties', 'linked_user_id')) {
            Schema::table('parties', function (Blueprint $table) {
                $table->foreignUuid('linked_user_id')->nullable()->constrained('users')->nullOnDelete();
                $table->index('linked_user_id');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('parties', 'linked_user_id')) {
            Schema::table('parties', function (Blueprint $table) {
                $table->dropIndex(['linked_user_id']);
                $table->dropConstrainedForeignId('linked_user_id');
            });
        }

        Schema::dropIfExists('party_links');
    }
};
