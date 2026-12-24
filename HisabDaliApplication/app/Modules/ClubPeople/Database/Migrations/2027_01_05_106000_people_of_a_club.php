<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * M51.01, M51.02 (batch 31) What a club writes of its people beside the
 * mosque's columns: the kind of a member (general, life, donor, or a word of
 * its own), and that a donor gives from abroad: who that is (government,
 * organisation, person, a Bangladeshi abroad) and the country. donor_from
 * null = a donor from Bangladesh. Written by
 * App\Modules\CommunityPeople\Support\People only.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('community_people', function (Blueprint $table) {
            $table->string('member_kind', 20)->nullable();
            $table->string('member_kind_words', 60)->nullable();
            $table->string('donor_from', 20)->nullable();
            $table->string('donor_country', 60)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('community_people', function (Blueprint $table) {
            $table->dropColumn(['member_kind', 'member_kind_words', 'donor_from', 'donor_country']);
        });
    }
};
