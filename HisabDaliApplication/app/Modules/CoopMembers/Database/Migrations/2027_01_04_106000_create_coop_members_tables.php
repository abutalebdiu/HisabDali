<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * M49.01 What M10 and community_people cannot hold of a member of an
 * association (batch 30): father's or husband's name, occupation, the
 * nominee, who introduced the member, the group or day of collection, and
 * whether the member agreed to get the account by SMS (no at the start).
 * Name, number, first and last day and the note stay where they are: the
 * person is a party with the role member and a row of community_people.
 * No number of an identity card. Added by hand; written by
 * App\Modules\CoopMembers only.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('coop_groups', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('business_id')->constrained()->cascadeOnDelete();
            $table->string('name', 60);
            // 0 = Sunday to 6 = Saturday; null = no fixed day.
            $table->smallInteger('collect_day')->nullable();
            $table->timestamp('archived_at')->nullable();
            $table->timestamps();
            $table->unique(['business_id', 'name']);
        });

        Schema::create('coop_members', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('business_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('party_id')->unique()->constrained('parties')->cascadeOnDelete();
            $table->string('guardian', 100)->nullable();
            $table->string('occupation', 60)->nullable();
            $table->string('nominee_name', 100)->nullable();
            $table->string('nominee_relation', 60)->nullable();
            $table->string('nominee_share', 100)->nullable();
            $table->foreignUuid('introducer_id')->nullable()->constrained('parties')->nullOnDelete();
            $table->foreignUuid('group_id')->nullable()->constrained('coop_groups')->nullOnDelete();
            $table->boolean('sms_ok')->default(false);
            // The day the member agreed or took it back, and who wrote it.
            $table->date('sms_ok_on')->nullable();
            $table->foreignUuid('sms_ok_by')->nullable()->constrained('users')->nullOnDelete();
            // "Only what is new since the last print" of the passbook (M49.04).
            $table->timestamp('passbook_printed_at')->nullable();
            $table->timestamps();
            $table->index(['business_id', 'group_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('coop_members');
        Schema::dropIfExists('coop_groups');
    }
};
