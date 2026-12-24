<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * M49.02 Savings of the members of an association. How much and how often
 * is a schedule (RegularDues\Support\DuePlans), what somebody has is read
 * from the ledger (2200 by party); here is only which kind of saving a sum
 * was for, the fines, and who asked for money back. Sums in paisa. Added by
 * hand (batch 30).
 */
return new class extends Migration
{
    public function up(): void
    {
        // One press of the sheet: a collection of a day, or the savings from before HisabDali.
        Schema::create('coop_saving_sheets', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('business_id')->constrained()->cascadeOnDelete();
            $table->string('kind', 10)->default('collect');
            $table->date('day');
            $table->foreignUuid('account_id')->nullable()->constrained('accounts')->restrictOnDelete();
            $table->string('group_words', 80)->nullable();
            $table->bigInteger('counted_paisa')->nullable();
            $table->string('note', 150)->nullable();
            $table->uuid('form_key');
            $table->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['business_id', 'form_key']);
            $table->index(['business_id', 'day']);
        });

        // Money asked back by a member: paid at once, or after another person said yes.
        Schema::create('coop_saving_backs', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('business_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('party_id')->constrained('parties')->restrictOnDelete();
            $table->string('series', 20)->default('main');
            $table->string('state', 10);
            $table->date('day');
            $table->bigInteger('amount_paisa');
            $table->foreignUuid('account_id')->constrained('accounts')->restrictOnDelete();
            $table->string('note', 150)->nullable();
            // The yes to paying although a loan is open, or to emptying the savings.
            $table->boolean('yes')->default(false);
            $table->uuid('form_key');
            $table->foreignUuid('voucher_id')->nullable()->unique()->constrained('vouchers')->restrictOnDelete();
            $table->foreignUuid('asked_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignUuid('answered_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('answered_at')->nullable();
            $table->string('answer_words', 200)->nullable();
            $table->timestamps();
            $table->unique(['business_id', 'form_key']);
            $table->index(['business_id', 'state']);
            $table->index('party_id');
        });

        // What moved for one member and one kind of saving; it stands while its voucher stands.
        Schema::create('coop_saving_rows', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('business_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('party_id')->constrained('parties')->restrictOnDelete();
            $table->foreignUuid('sheet_id')->nullable()->constrained('coop_saving_sheets')->cascadeOnDelete();
            $table->foreignUuid('voucher_id')->constrained('vouchers')->restrictOnDelete();
            $table->string('series', 20)->default('main');
            $table->string('way', 5);
            $table->date('day');
            $table->bigInteger('saving_paisa')->default(0);
            // Saved while nothing was agreed for this kind of saving: not laid over due days of an agreement made later.
            $table->boolean('loose')->default(false);
            $table->bigInteger('fine_paisa')->default(0);
            // What the rule proposed, up to which due day that is settled now, and why less was taken.
            $table->bigInteger('fine_asked_paisa')->default(0);
            $table->date('fined_until')->nullable();
            $table->string('fine_why', 120)->nullable();
            $table->timestamps();
            $table->unique(['voucher_id', 'series']);
            $table->index(['business_id', 'day']);
            $table->index(['party_id', 'series']);
        });

        // An SMS about what has not come yet: at most one a day for a member.
        Schema::create('coop_saving_reminders', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('business_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('party_id')->constrained('parties')->cascadeOnDelete();
            $table->date('day');
            $table->string('state', 10);
            $table->foreignUuid('sms_message_id')->nullable()->constrained('sms_messages')->nullOnDelete();
            $table->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['business_id', 'party_id', 'day']);
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement("ALTER TABLE coop_saving_sheets ADD CONSTRAINT coop_saving_sheets_kind_check CHECK ((kind = 'collect' AND account_id IS NOT NULL) OR (kind = 'old' AND account_id IS NULL))");
            DB::statement("ALTER TABLE coop_saving_backs ADD CONSTRAINT coop_saving_backs_state_check CHECK (amount_paisa > 0 AND state IN ('waiting', 'paid', 'refused', 'dropped') AND (state = 'paid') = (voucher_id IS NOT NULL))");
            DB::statement("ALTER TABLE coop_saving_rows ADD CONSTRAINT coop_saving_rows_way_check CHECK (saving_paisa >= 0 AND fine_paisa >= 0 AND fine_asked_paisa >= 0 AND ((way = 'in' AND saving_paisa + fine_paisa > 0) OR (way IN ('old', 'out') AND saving_paisa > 0 AND fine_paisa = 0)))");
        }
    }

    public function down(): void
    {
        foreach (['coop_saving_reminders', 'coop_saving_rows', 'coop_saving_backs', 'coop_saving_sheets'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
