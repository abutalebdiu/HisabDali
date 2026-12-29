<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * M73.01, M74.02 Classes and batches, students, who is in which class from a
 * day to a day, and the consent of the guardians. Most students are
 * children: only the name (encrypted), a number, class, roll, the guardian
 * (a party of M10) and the days of coming and going stand here. No birth
 * date, picture, religion, health, marks or address, and no free words.
 * edu_consents is a proof (law of 2026, section 5(4)): rows are only added.
 * Written by App\Modules\EduStudents only. Added by hand (batch 43); the page
 * of the classes started from "php artisan hisab:crud school_classes".
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('edu_groups', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('business_id')->constrained()->cascadeOnDelete();
            $table->string('house', 20);
            // A class ("পঞ্চম") or a batch ("SSC ২০২৭ গণিত").
            $table->string('name', 80);
            $table->string('section', 40)->nullable();
            $table->integer('sort')->default(0);
            $table->integer('seats')->nullable();
            // The operation of a batch of a coaching centre (EduBatches); a class has none.
            $table->foreignUuid('operation_id')->nullable()->unique()->constrained('operations')->nullOnDelete();
            $table->string('state', 10)->default('open');
            $table->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['business_id', 'house', 'state', 'sort']);
        });

        Schema::create('edu_students', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('business_id')->constrained()->cascadeOnDelete();
            $table->string('house', 20);
            $table->integer('number');
            // Encrypted; empty once the name is taken off.
            $table->text('name_enc')->nullable();
            // The guardian. Not deleted with the party: M10 says "in use" instead.
            $table->foreignUuid('party_id')->constrained('parties');
            $table->string('relation', 12);
            $table->date('admitted_on');
            $table->date('left_on')->nullable();
            $table->string('left_why', 12)->nullable();
            $table->timestamp('wiped_at')->nullable();
            $table->uuid('form_key')->nullable();
            $table->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['business_id', 'house', 'number']);
            $table->unique(['business_id', 'form_key']);
            $table->index(['business_id', 'party_id']);
            $table->index(['business_id', 'house', 'left_on']);
        });

        Schema::create('edu_enrolments', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('business_id')->constrained()->cascadeOnDelete();
            $table->string('house', 20);
            $table->foreignUuid('student_id')->constrained('edu_students')->cascadeOnDelete();
            $table->foreignUuid('group_id')->constrained('edu_groups')->cascadeOnDelete();
            // The year of a class ("2027"); a batch has none.
            $table->smallInteger('year')->nullable();
            $table->integer('roll')->nullable();
            $table->date('from_on');
            // The last day; empty = still there. The day before from_on = changed on the very first day, never really there.
            $table->date('until_on')->nullable();
            $table->string('why', 12)->nullable();
            $table->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['business_id', 'house', 'group_id', 'until_on']);
            $table->index('student_id');
        });

        Schema::create('edu_consents', function (Blueprint $table) {
            $table->uuid('id')->primary();
            // The newest row counts.
            $table->bigInteger('seq')->generatedAs()->always()->unique();
            $table->foreignUuid('business_id')->constrained()->cascadeOnDelete();
            $table->string('house', 20);
            $table->foreignUuid('student_id')->constrained('edu_students')->cascadeOnDelete();
            $table->foreignUuid('party_id')->constrained('parties');
            $table->string('kind', 10);
            $table->boolean('given');
            $table->date('day');
            $table->string('how', 10);
            // Which text was agreed to (config hisabdali.edu_students.consent_version).
            $table->string('version', 20);
            // Who wrote it down; no foreign key, so that this row never changes.
            $table->uuid('created_by')->nullable();
            $table->timestamp('created_at')->nullable();
            $table->index(['business_id', 'student_id', 'kind', 'seq']);
        });

        if (DB::getDriverName() === 'pgsql') {
            foreach (['edu_groups', 'edu_students', 'edu_enrolments', 'edu_consents'] as $table) {
                DB::statement("ALTER TABLE {$table} ADD CONSTRAINT {$table}_house_check CHECK (house IN ('school', 'coaching'))");
            }

            DB::statement("ALTER TABLE edu_groups ADD CONSTRAINT edu_groups_state_check CHECK (state IN ('open', 'closed'))");
            DB::statement("CREATE UNIQUE INDEX edu_groups_name_unique ON edu_groups (business_id, house, lower(name), lower(coalesce(section, ''))) WHERE state = 'open'");
            DB::statement("ALTER TABLE edu_students ADD CONSTRAINT edu_students_relation_check CHECK (relation IN ('father', 'mother', 'guardian') OR (relation = 'self' AND house = 'coaching'))");
            DB::statement("ALTER TABLE edu_students ADD CONSTRAINT edu_students_left_check CHECK ((left_on IS NULL) = (left_why IS NULL) AND (left_why IS NULL OR left_why IN ('finished', 'moved', 'fees', 'other')))");
            DB::statement('ALTER TABLE edu_students ADD CONSTRAINT edu_students_wiped_check CHECK (wiped_at IS NULL OR (name_enc IS NULL AND left_on IS NOT NULL))');
            DB::statement('ALTER TABLE edu_enrolments ADD CONSTRAINT edu_enrolments_days_check CHECK (until_on IS NULL OR until_on >= from_on - 1)');
            DB::statement("CREATE UNIQUE INDEX edu_enrolments_school_unique ON edu_enrolments (student_id) WHERE until_on IS NULL AND house = 'school'");
            DB::statement('CREATE UNIQUE INDEX edu_enrolments_group_unique ON edu_enrolments (student_id, group_id) WHERE until_on IS NULL');
            DB::statement('CREATE UNIQUE INDEX edu_enrolments_roll_unique ON edu_enrolments (group_id, coalesce(year, 0), roll) WHERE until_on IS NULL AND roll IS NOT NULL');
            DB::statement("ALTER TABLE edu_consents ADD CONSTRAINT edu_consents_check CHECK (kind IN ('data', 'sms') AND how IN ('paper', 'present', 'phone'))");
            // Only added to. They go with a business that is closed for good, and only then (EduStudents\Support\Students::forget).
            DB::unprepared(<<<'SQL'
                CREATE OR REPLACE FUNCTION edu_consents_are_final() RETURNS trigger AS $$
                BEGIN
                    IF TG_OP = 'DELETE' AND current_setting('hisabdali.edu_forget', true) = 'on' THEN
                        RETURN OLD;
                    END IF;
                    RAISE EXCEPTION 'A consent is never changed or deleted; add a new row instead';
                END;
                $$ LANGUAGE plpgsql;

                CREATE TRIGGER edu_consents_final BEFORE UPDATE OR DELETE ON edu_consents
                    FOR EACH ROW EXECUTE FUNCTION edu_consents_are_final();
                SQL);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('edu_consents');
        Schema::dropIfExists('edu_enrolments');
        Schema::dropIfExists('edu_students');
        Schema::dropIfExists('edu_groups');

        if (DB::getDriverName() === 'pgsql') {
            DB::statement('DROP FUNCTION IF EXISTS edu_consents_are_final()');
        }
    }
};
