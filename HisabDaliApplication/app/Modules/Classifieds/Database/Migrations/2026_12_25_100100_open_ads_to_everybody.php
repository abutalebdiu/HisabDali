<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * M80.04 to M80.11 What an ad needs once everybody can see it: its address,
 * its place in the list, what was found when it was sent, what lifts or lowers
 * it and until when. ad_days counts views and contacts by the day,
 * ad_sanctions says who is hidden or shut out and why, ad_sms are the few SMS
 * HisabDali pays for. A category may keep its own days and may let known
 * people's ads go live by themselves. Added by hand (batch 20).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('ads', function (Blueprint $table) {
            // /ads/{slug}; given with the number and kept.
            $table->string('slug', 100)->nullable()->unique();
            // What the server found when it was sent: list of {key, ...}, for the admin.
            $table->jsonb('flags')->default('[]');
            $table->timestamp('reviewed_at')->nullable();
            // A key of ad_reject_reasons, when it was refused or sent back.
            $table->string('reason_key', 40)->nullable();
            // The order of the list: when it went live, was renewed or lifted.
            $table->timestamp('listed_at')->nullable();
            $table->timestamp('renewed_at')->nullable();
            $table->timestamp('warned_at')->nullable();
            // At the end of the list until then (the same ad given again and again).
            $table->timestamp('low_until')->nullable();
            // Live, but kept from everybody until an admin has looked: reports.
            $table->timestamp('held_at')->nullable();
            $table->string('held_why', 20)->nullable();
            $table->timestamp('top_until')->nullable();
            $table->timestamp('urgent_until')->nullable();
            $table->timestamp('highlight_until')->nullable();
            $table->timestamp('spotlight_until')->nullable();
            $table->timestamp('sold_at')->nullable();
            $table->unsignedBigInteger('sold_paisa')->nullable();

            $table->index(['state', 'listed_at']);
            $table->index(['state', 'expires_at']);
        });

        DB::table('ads')->whereNotNull('number')->update(['slug' => DB::raw('lower(number)')]);
        DB::table('ads')->where('state', 'live')->update(['live_at' => DB::raw('coalesce(live_at, submitted_at)'), 'listed_at' => DB::raw('coalesce(live_at, submitted_at)'), 'expires_at' => DB::raw("coalesce(expires_at, submitted_at + interval '60 days')")]);

        Schema::table('ad_categories', function (Blueprint $table) {
            $table->boolean('auto_live')->default(false);
            $table->smallInteger('life_days')->nullable();
        });

        Schema::create('ad_days', function (Blueprint $table) {
            $table->foreignUuid('ad_id')->constrained('ads')->cascadeOnDelete();
            $table->date('day');
            foreach (['views', 'numbers', 'chats', 'offers', 'calls', 'saves'] as $what) {
                $table->unsignedInteger($what)->default(0);
            }
            $table->primary(['ad_id', 'day']);
            $table->index('day');
        });

        Schema::create('ad_sanctions', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('user_id')->constrained('users')->cascadeOnDelete();
            // low: the ad stands last; hidden: all ads of the person are off; banned: that, and no new ad, chat or offer.
            $table->string('kind', 10);
            // Which step of the ladder of repeated ads; null when an admin gave it by hand.
            $table->unsignedSmallInteger('step')->nullable();
            $table->string('reason', 500);
            $table->foreignUuid('ad_id')->nullable()->constrained('ads')->nullOnDelete();
            $table->timestamp('from_at');
            // Null: until an admin lifts it.
            $table->timestamp('until_at')->nullable();
            $table->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('lifted_at')->nullable();
            $table->foreignUuid('lifted_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('lift_reason', 500)->nullable();
            $table->timestamps();

            $table->index(['user_id', 'kind', 'until_at']);
        });

        Schema::create('ad_sms', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('user_id')->constrained('users')->cascadeOnDelete();
            $table->foreignUuid('ad_id')->nullable()->constrained('ads')->nullOnDelete();
            $table->string('event', 20);
            $table->string('status', 10)->default('queued');
            $table->string('reason', 60)->nullable();
            $table->text('body');
            $table->unsignedSmallInteger('segments')->default(1);
            $table->string('dedupe_key', 160)->unique();
            $table->timestamp('scheduled_for')->nullable();
            $table->timestamp('sent_at')->nullable();
            $table->timestamps();

            $table->index(['status', 'scheduled_for']);
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement("ALTER TABLE ads ADD CONSTRAINT ads_flags_check CHECK (jsonb_typeof(flags) = 'array')");
            DB::statement('ALTER TABLE ads ADD CONSTRAINT ads_slug_check CHECK (number IS NULL OR slug IS NOT NULL)');
            DB::statement("ALTER TABLE ads ADD CONSTRAINT ads_live_check CHECK (state <> 'live' OR (live_at IS NOT NULL AND listed_at IS NOT NULL AND expires_at IS NOT NULL))");
            DB::statement('ALTER TABLE ads ADD CONSTRAINT ads_sold_check CHECK (sold_paisa IS NULL OR sold_paisa > 0)');
            DB::statement('ALTER TABLE ad_categories ADD CONSTRAINT ad_categories_life_check CHECK (life_days IS NULL OR life_days BETWEEN 1 AND 365)');
            DB::statement("ALTER TABLE ad_sanctions ADD CONSTRAINT ad_sanctions_kind_check CHECK (kind IN ('low', 'hidden', 'banned'))");
            DB::statement("ALTER TABLE ad_sms ADD CONSTRAINT ad_sms_status_check CHECK (status IN ('queued', 'sending', 'sent', 'failed', 'skipped'))");
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('ad_sms');
        Schema::dropIfExists('ad_sanctions');
        Schema::dropIfExists('ad_days');

        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE ad_categories DROP CONSTRAINT IF EXISTS ad_categories_life_check');

            foreach (['flags', 'slug', 'live', 'sold'] as $name) {
                DB::statement('ALTER TABLE ads DROP CONSTRAINT IF EXISTS ads_'.$name.'_check');
            }
        }

        Schema::table('ad_categories', fn (Blueprint $table) => $table->dropColumn(['auto_live', 'life_days']));
        Schema::table('ads', function (Blueprint $table) {
            $table->dropIndex(['state', 'listed_at']);
            $table->dropIndex(['state', 'expires_at']);
            $table->dropUnique(['slug']);
            $table->dropColumn(['slug', 'flags', 'reviewed_at', 'reason_key', 'listed_at', 'renewed_at', 'warned_at', 'low_until', 'held_at', 'held_why', 'top_until', 'urgent_until', 'highlight_until', 'spotlight_until', 'sold_at', 'sold_paisa']);
        });
    }
};
