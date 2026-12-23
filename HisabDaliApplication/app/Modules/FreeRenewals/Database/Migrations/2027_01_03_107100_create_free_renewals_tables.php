<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * M47.05 Domains, hosting and the like of clients. The last day stands here
 * and nowhere else: a paper of M34 needs a file, which a domain seldom has,
 * so the reminder comes from here, and a bill that is kept as a paper of M34
 * goes there without a last day. Never a password or a key. Added by hand
 * (batch 29).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('free_renewals', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('business_id')->constrained()->cascadeOnDelete();
            // The client, a party of M10.
            $table->foreignUuid('party_id')->constrained('parties')->restrictOnDelete();
            $table->foreignUuid('project_id')->nullable()->constrained('free_projects')->nullOnDelete();
            $table->string('kind', 20);
            // "example.com".
            $table->string('name', 120);
            $table->string('provider', 80)->nullable();
            // Who pays the provider: the agency (us) or the client.
            $table->string('payer', 10)->default('us');
            $table->date('ends_on');
            // How long a renewal runs, in months.
            $table->smallInteger('months')->default(12);
            // The provider renews it by itself.
            $table->boolean('auto_renew')->default(false);
            // On wish: what the provider asks and what the client pays, in hundredths of the currency.
            $table->bigInteger('cost_minor')->nullable();
            $table->char('cost_currency', 3)->nullable();
            $table->bigInteger('price_minor')->nullable();
            $table->char('price_currency', 3)->nullable();
            $table->string('notes', 300)->nullable();
            $table->string('state', 10)->default('active');
            $table->string('state_reason', 250)->nullable();
            // The last reminder: for which last day, and how many days before (0: it has ended).
            $table->date('told_for')->nullable();
            $table->smallInteger('told_step')->nullable();
            $table->uuid('form_key');
            $table->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['business_id', 'form_key']);
            $table->index(['business_id', 'state', 'ends_on']);
            $table->index(['party_id', 'state']);
            $table->index('project_id');
        });

        // Each time it was renewed.
        Schema::create('free_renewal_steps', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('business_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('renewal_id')->constrained('free_renewals')->cascadeOnDelete();
            $table->date('from_on');
            $table->date('until_on');
            $table->date('done_on');
            // The expense written with it, and the draft for the client.
            $table->foreignUuid('voucher_id')->nullable()->constrained('vouchers')->nullOnDelete();
            $table->foreignUuid('invoice_id')->nullable()->constrained('free_invoices')->nullOnDelete();
            $table->string('note', 200)->nullable();
            $table->timestamp('undone_at')->nullable();
            $table->string('undo_reason', 250)->nullable();
            $table->uuid('form_key');
            $table->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['business_id', 'form_key']);
            $table->index(['renewal_id', 'created_at']);
            $table->index('voucher_id');
            $table->index('invoice_id');
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement("ALTER TABLE free_renewals ADD CONSTRAINT free_renewals_words_check CHECK (payer IN ('us', 'client') AND state IN ('active', 'ended') AND months BETWEEN 1 AND 120)");
            DB::statement('ALTER TABLE free_renewals ADD CONSTRAINT free_renewals_sums_check CHECK ((cost_minor IS NULL) = (cost_currency IS NULL) AND (price_minor IS NULL) = (price_currency IS NULL) AND (cost_minor IS NULL OR cost_minor > 0) AND (price_minor IS NULL OR price_minor > 0))');
            DB::statement('ALTER TABLE free_renewal_steps ADD CONSTRAINT free_renewal_steps_days_check CHECK (until_on > from_on)');
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('free_renewal_steps');
        Schema::dropIfExists('free_renewals');
    }
};
