<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * M26.05 The security review before the marketplace opens to everybody: the
 * reviews (what the server saw, two signatures, until when it counts), the
 * points a person ticked, and the findings. A critical or high finding can
 * never be "accepted"; the table says so too. Added by hand (batch 18).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('launch_reviews', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('started_by')->nullable()->constrained('users')->nullOnDelete();
            // [{key, area, severity, ok, values}] of the last look of the server.
            $table->jsonb('checks')->nullable();
            $table->timestamp('checked_at')->nullable();
            $table->foreignUuid('sign1_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('sign1_at')->nullable();
            $table->foreignUuid('sign2_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('sign2_at')->nullable();
            $table->timestamp('passed_at')->nullable();
            $table->timestamp('valid_until')->nullable();
            $table->timestamp('ended_at')->nullable();
            // finding, hand, newer
            $table->string('ended_why', 20)->nullable();
            $table->string('ended_note', 300)->nullable();
            $table->timestamps();

            $table->index(['created_at']);
        });

        Schema::create('launch_points', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('launch_review_id')->constrained('launch_reviews')->cascadeOnDelete();
            $table->string('point', 30);
            $table->boolean('ok');
            $table->string('note', 500);
            $table->foreignUuid('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('seen_at');
            $table->timestamps();

            $table->unique(['launch_review_id', 'point']);
        });

        Schema::create('launch_findings', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('number', 20)->unique();
            $table->foreignUuid('launch_review_id')->nullable()->constrained('launch_reviews')->nullOnDelete();
            // server (opened and closed by the check with check_key) or person.
            $table->string('source', 10)->default('person');
            $table->string('check_key', 30)->nullable();
            $table->string('area', 20);
            $table->string('severity', 10);
            $table->string('title', 200)->nullable();
            $table->text('detail')->nullable();
            $table->jsonb('found')->nullable();
            $table->foreignUuid('owner_id')->nullable()->constrained('users')->nullOnDelete();
            $table->date('due_on');
            $table->string('state', 10)->default('open');
            $table->string('fix_note', 1000)->nullable();
            $table->foreignUuid('fixed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('fixed_at')->nullable();
            $table->string('close_note', 1000)->nullable();
            $table->foreignUuid('closed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('closed_at')->nullable();
            $table->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['state', 'severity']);
            $table->index(['check_key', 'state']);
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement("ALTER TABLE launch_reviews ADD CONSTRAINT launch_reviews_check CHECK ((ended_at IS NULL) = (ended_why IS NULL) AND (passed_at IS NULL OR (sign1_at IS NOT NULL AND sign2_at IS NOT NULL AND valid_until IS NOT NULL)) AND (sign1_by IS NULL OR sign2_by IS NULL OR sign1_by <> sign2_by))");
            DB::statement("ALTER TABLE launch_findings ADD CONSTRAINT launch_findings_check CHECK (source IN ('server', 'person') AND (source = 'server') = (check_key IS NOT NULL) AND severity IN ('critical', 'high', 'medium', 'low') AND state IN ('open', 'checking', 'fixed', 'accepted') AND (state IN ('fixed', 'accepted')) = (closed_at IS NOT NULL))");
            DB::statement("ALTER TABLE launch_findings ADD CONSTRAINT launch_findings_grave_check CHECK (state <> 'accepted' OR severity IN ('medium', 'low'))");
            // One open finding for each check of the server, also when two look at once.
            DB::statement("CREATE UNIQUE INDEX launch_findings_one_open ON launch_findings (check_key) WHERE check_key IS NOT NULL AND state <> 'fixed'");
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('launch_findings');
        Schema::dropIfExists('launch_points');
        Schema::dropIfExists('launch_reviews');
        DB::table('settings')->whereIn('key', ['launch_review.settings', 'launch_review.shop'])->delete();
    }
};
