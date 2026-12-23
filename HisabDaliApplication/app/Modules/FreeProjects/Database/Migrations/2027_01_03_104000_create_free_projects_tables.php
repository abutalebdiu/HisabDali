<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * M47.01 Clients and projects of a freelancer or an IT agency (batch 29).
 *
 * free_clients stands beside the person or company of M10 (parties) and
 * keeps what M10 cannot: e-mail, country, currency, foreign phone, the
 * address for the invoice. free_projects has the id of its operation (type
 * freelance_project), which holds the number (FP-…) and the state. All
 * money is in the currency of the project, in whole hundredths; taka stands
 * only in the books. Written by App\Modules\FreeProjects\Support.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('free_clients', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('business_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('party_id')->unique()->constrained('parties')->cascadeOnDelete();
            $table->string('email', 150)->nullable();
            // As the person writes it: "United States", "বাংলাদেশ".
            $table->string('country', 60)->nullable();
            // The currency he or she usually pays in.
            $table->string('currency', 3)->default('BDT');
            // A number of another country, as text; a mobile of Bangladesh stands in M10.
            $table->string('phone', 40)->nullable();
            $table->string('bill_address', 300)->nullable();
            $table->string('tax_no', 60)->nullable();
            // Language of the papers for this client: bn, en, or empty (English for a foreign currency).
            $table->string('paper_lang', 2)->nullable();
            $table->string('notes', 1000)->nullable();
            $table->timestamps();
            $table->index('business_id');
        });

        Schema::create('free_projects', function (Blueprint $table) {
            // The same as operation_id.
            $table->uuid('id')->primary();
            $table->foreignUuid('operation_id')->unique()->constrained('operations')->cascadeOnDelete();
            $table->foreignUuid('business_id')->constrained()->cascadeOnDelete();
            // The client.
            $table->foreignUuid('party_id')->constrained('parties');
            $table->string('name', 120);
            // fixed (one price), hourly, monthly (a sum each month).
            $table->string('kind', 10);
            $table->string('currency', 3);
            // Whole price (fixed) or the sum of a month (monthly), in hundredths of the currency.
            $table->unsignedBigInteger('price_minor')->nullable();
            // Price of an hour.
            $table->unsignedBigInteger('hour_minor')->nullable();
            // Most hours agreed, in minutes: of the whole project, or of a month when the kind is monthly.
            $table->unsignedInteger('cap_minutes')->nullable();
            $table->string('source', 12)->default('direct');
            $table->string('source_words', 60)->nullable();
            $table->date('starts_on');
            $table->date('ends_on')->nullable();
            // The operation's status: planned, active, paused, completed, cancelled.
            $table->string('state', 12)->default('planned');
            $table->date('completed_on')->nullable();
            $table->date('cancelled_on')->nullable();
            $table->string('notes', 1000)->nullable();
            $table->uuid('form_key')->nullable();
            $table->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['business_id', 'form_key']);
            $table->index(['business_id', 'state', 'ends_on']);
            $table->index('party_id');
        });

        // Who works on it: a member with a login, or a person of M10 (FreeTeam).
        Schema::create('free_project_people', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('business_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('project_id')->constrained('free_projects')->cascadeOnDelete();
            $table->foreignUuid('membership_id')->nullable()->constrained('memberships')->cascadeOnDelete();
            $table->foreignUuid('party_id')->nullable()->constrained('parties')->cascadeOnDelete();
            $table->timestamps();
            $table->unique(['project_id', 'membership_id']);
            $table->unique(['project_id', 'party_id']);
            $table->index('membership_id');
            $table->index('party_id');
            $table->index('business_id');
        });

        Schema::create('free_milestones', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('business_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('project_id')->constrained('free_projects')->cascadeOnDelete();
            $table->string('name', 150);
            $table->date('due_on')->nullable();
            $table->unsignedBigInteger('price_minor');
            // First day of the month this row stands for (kind monthly).
            $table->date('month')->nullable();
            $table->date('done_on')->nullable();
            $table->foreignUuid('done_by')->nullable()->constrained('users')->nullOnDelete();
            // The invoice (free_invoices, M47.02) it stands on; set by Milestones::billed().
            $table->uuid('invoice_id')->nullable()->index();
            $table->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->uuid('form_key')->nullable()->unique();
            $table->timestamps();
            $table->unique(['project_id', 'month']);
            $table->index(['project_id', 'due_on']);
            $table->index('business_id');
        });

        Schema::create('free_price_changes', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('business_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('project_id')->constrained('free_projects')->cascadeOnDelete();
            $table->date('on_day');
            // price (price_minor) or hour (hour_minor).
            $table->string('what', 8);
            $table->unsignedBigInteger('old_minor')->nullable();
            $table->unsignedBigInteger('new_minor')->nullable();
            $table->string('reason', 250);
            $table->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['project_id', 'on_day']);
            $table->index('business_id');
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement("ALTER TABLE free_projects ADD CONSTRAINT free_projects_kind_check CHECK (kind IN ('fixed', 'hourly', 'monthly'))");
            DB::statement("ALTER TABLE free_projects ADD CONSTRAINT free_projects_state_check CHECK (state IN ('planned', 'active', 'paused', 'completed', 'cancelled'))");
            DB::statement('ALTER TABLE free_projects ADD CONSTRAINT free_projects_id_check CHECK (id = operation_id)');
            DB::statement('ALTER TABLE free_projects ADD CONSTRAINT free_projects_days_check CHECK (ends_on IS NULL OR ends_on >= starts_on)');
            DB::statement('ALTER TABLE free_project_people ADD CONSTRAINT free_project_people_one_check CHECK (membership_id IS NOT NULL OR party_id IS NOT NULL)');
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('free_price_changes');
        Schema::dropIfExists('free_milestones');
        Schema::dropIfExists('free_project_people');
        Schema::dropIfExists('free_projects');
        Schema::dropIfExists('free_clients');
    }
};
