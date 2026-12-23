<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** M80.13 Who somebody is: what a person sent to get the verified mark, and what was decided. A row stays as history when it is over; name, number, birth date and pictures go. Written only by IdentityChecks. Added by hand (batch 22). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('identity_checks', function (Blueprint $table) {
            $table->uuid('id')->primary();
            // IC-000001; the admin and the person speak of it by this number.
            $table->string('number', 20)->unique();
            $table->foreignUuid('user_id')->constrained('users')->cascadeOnDelete();
            $table->string('state', 10)->default('waiting');
            // As on the NID. All encrypted (App\Support\Security\EncryptsSensitive), and empty again once they are not needed.
            $table->text('name_enc')->nullable();
            $table->text('nid_enc')->nullable();
            $table->char('nid_hash', 64)->nullable();
            $table->string('nid_last4', 4)->nullable();
            // HMAC of the 13 digits an old NID and its 17 digit form share: both are one person.
            $table->char('nid_key', 64)->nullable();
            $table->text('birth_date_enc')->nullable();
            // The account as it was that day: the admin sees when its name or number changed since.
            $table->string('account_name', 191)->nullable();
            $table->string('account_mobile_last4', 4)->nullable();
            $table->string('rules_version', 20)->nullable();
            $table->timestamp('agreed_at')->nullable();
            $table->timestamp('sent_at');
            $table->timestamp('decided_at')->nullable();
            $table->foreignUuid('decided_by')->nullable()->constrained('users')->nullOnDelete();
            // Why it was refused or ended: a key of a fixed list, and words for the person.
            $table->string('reason', 20)->nullable();
            $table->string('note', 500)->nullable();
            $table->timestamp('ended_at')->nullable();
            // The day the pictures go (and, unless the mark stands, everything else that is private); null once it is done.
            $table->date('purge_on')->nullable();
            $table->timestamps();

            $table->index(['state', 'sent_at']);
            $table->index(['user_id', 'sent_at']);
            $table->index('nid_key');
            $table->index('purge_on');
        });

        Schema::create('identity_papers', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('identity_check_id')->constrained('identity_checks')->cascadeOnDelete();
            $table->string('kind', 10);
            $table->string('file_path', 200);
            $table->timestamp('created_at');

            $table->unique(['identity_check_id', 'kind']);
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement("ALTER TABLE identity_checks ADD CONSTRAINT identity_checks_state_check CHECK (state IN ('waiting', 'verified', 'refused', 'ended'))");
            DB::statement("ALTER TABLE identity_papers ADD CONSTRAINT identity_papers_kind_check CHECK (kind IN ('front', 'back', 'selfie'))");
            // One open check of a person (lists of ads ask this index who is verified, too); one person behind an NID.
            DB::statement("CREATE UNIQUE INDEX identity_checks_open_unique ON identity_checks (user_id) WHERE state IN ('waiting', 'verified')");
            DB::statement("CREATE UNIQUE INDEX identity_checks_nid_unique ON identity_checks (nid_key) WHERE state = 'verified'");
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('identity_papers');
        Schema::dropIfExists('identity_checks');
    }
};
