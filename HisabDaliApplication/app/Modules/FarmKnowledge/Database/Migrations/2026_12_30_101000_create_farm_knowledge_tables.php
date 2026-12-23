<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * M27.03 The checked store of farming knowledge. One row of farm_knowledge_entries is one version of an entry;
 * its key stays the same through all versions. At most one version of a key is being written and one is shown.
 * Added by hand (batch 25).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('farm_knowledge_entries', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('key', 60);
            $table->unsignedInteger('version')->default(1);
            $table->string('state', 20)->default('draft');
            $table->string('subject', 10);
            $table->string('kind', 20);
            $table->jsonb('animal_kinds')->default('[]');
            $table->string('name_bn', 120);
            $table->string('name_en', 120);
            $table->string('local_names', 300)->nullable();
            $table->jsonb('signs')->default('{}');
            $table->text('looks_like')->nullable();
            $table->jsonb('months')->default('[]');
            $table->string('weather', 500)->nullable();
            $table->text('first_steps')->nullable();
            $table->text('prevention')->nullable();
            $table->string('see_somebody', 1000)->nullable();
            $table->jsonb('sources')->default('[]');
            $table->string('change_note', 300)->nullable();
            $table->string('back_note', 500)->nullable();
            $table->text('search_text')->default('');
            $table->unsignedInteger('rev')->default(1);
            $table->jsonb('writers')->default('[]');
            $table->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignUuid('sent_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('sent_at')->nullable();
            $table->foreignUuid('checked_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('checker_name', 120)->nullable();
            $table->string('checker_post', 160)->nullable();
            $table->timestampTz('checked_at')->nullable();
            $table->timestampTz('published_at')->nullable();
            $table->date('check_again_on')->nullable();
            $table->timestampTz('told_at')->nullable();
            $table->timestampTz('outdated_at')->nullable();
            $table->foreignUuid('withdrawn_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('withdrawn_at')->nullable();
            $table->string('withdraw_reason', 500)->nullable();
            $table->timestampsTz();

            $table->unique(['key', 'version']);
            $table->index(['subject', 'state', 'kind']);
            $table->index(['state', 'check_again_on']);
        });

        DB::statement("create unique index farm_knowledge_entries_one_shown on farm_knowledge_entries (key) where state in ('published', 'outdated')");
        DB::statement("create unique index farm_knowledge_entries_one_written on farm_knowledge_entries (key) where state in ('draft', 'in_check')");
        DB::statement("alter table farm_knowledge_entries add constraint farm_knowledge_entries_state_check check (state in ('draft', 'in_check', 'published', 'outdated', 'withdrawn', 'replaced'))");
        DB::statement("alter table farm_knowledge_entries add constraint farm_knowledge_entries_subject_check check (subject in ('crop', 'animal', 'fish'))");

        Schema::create('farm_knowledge_entry_crops', function (Blueprint $table) {
            $table->foreignUuid('entry_id')->constrained('farm_knowledge_entries')->cascadeOnDelete();
            $table->foreignUuid('crop_id')->constrained('crops')->restrictOnDelete();
            $table->primary(['entry_id', 'crop_id']);
            $table->index('crop_id');
        });

        Schema::create('farm_knowledge_treatments', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('entry_id')->constrained('farm_knowledge_entries')->cascadeOnDelete();
            $table->unsignedSmallInteger('sort')->default(0);
            $table->boolean('is_medicine')->default(true);
            $table->string('ingredient', 160);
            $table->string('group_name', 160)->nullable();
            $table->decimal('dose_from', 12, 4)->nullable();
            $table->decimal('dose_to', 12, 4)->nullable();
            $table->string('dose_unit', 20)->nullable();
            $table->string('dose_per', 20)->nullable();
            // How much spray water a piece of land needs, for the reckoner; only with a dose for a crop.
            $table->decimal('water_litre', 12, 4)->nullable();
            $table->string('water_per', 20)->nullable();
            $table->unsignedSmallInteger('times_max')->nullable();
            $table->unsignedSmallInteger('gap_days')->nullable();
            // Days to wait: before the harvest or catch, before milk, meat and eggs are sold.
            $table->unsignedSmallInteger('wait_harvest')->nullable();
            $table->unsignedSmallInteger('wait_milk')->nullable();
            $table->unsignedSmallInteger('wait_meat')->nullable();
            $table->unsignedSmallInteger('wait_eggs')->nullable();
            $table->text('safety')->nullable();
            $table->boolean('registered')->nullable();
            $table->timestampsTz();
            $table->index(['entry_id', 'sort']);
        });

        Schema::create('farm_knowledge_photos', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('entry_id')->constrained('farm_knowledge_entries')->cascadeOnDelete();
            $table->unsignedSmallInteger('sort')->default(0);
            // Versions share the file: it goes when no row names it any more.
            $table->string('path', 200)->index();
            $table->string('caption', 160)->nullable();
            $table->string('taken_by', 120);
            $table->string('right', 20);
            $table->string('right_note', 200)->nullable();
            $table->unsignedInteger('width')->default(0);
            $table->unsignedInteger('height')->default(0);
            $table->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('created_at')->nullable();
            $table->index(['entry_id', 'sort']);
        });

        Schema::create('farm_knowledge_reports', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('entry_id')->constrained('farm_knowledge_entries')->cascadeOnDelete();
            $table->foreignUuid('business_id')->nullable()->constrained('businesses')->nullOnDelete();
            $table->foreignUuid('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('text', 1000);
            $table->string('state', 10)->default('new');
            $table->string('note', 500)->nullable();
            $table->foreignUuid('done_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('done_at')->nullable();
            $table->timestampsTz();
            $table->index(['state', 'created_at']);
            $table->index(['business_id', 'created_at']);
            $table->index('user_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('farm_knowledge_reports');
        Schema::dropIfExists('farm_knowledge_photos');
        Schema::dropIfExists('farm_knowledge_treatments');
        Schema::dropIfExists('farm_knowledge_entry_crops');
        Schema::dropIfExists('farm_knowledge_entries');
    }
};
