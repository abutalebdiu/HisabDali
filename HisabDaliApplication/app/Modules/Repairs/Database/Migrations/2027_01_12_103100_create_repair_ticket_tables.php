<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * M63.03 Things taken in for repair (batch 38): a ticket is an operation
 * repair_ticket with the same id; its parts, its steps, and what was billed
 * when it was handed back. The customer is always a party: no mobile here.
 * There is no field for the lock or password of a phone, on purpose. Money is
 * read from the vouchers.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('repair_tickets', function (Blueprint $table) {
            // The same as operation_id.
            $table->uuid('id')->primary();
            $table->foreignUuid('operation_id')->unique()->constrained('operations')->cascadeOnDelete();
            $table->foreignUuid('business_id')->constrained('businesses')->cascadeOnDelete();
            // Own running number of the business: on the slip and on the tag.
            $table->unsignedInteger('serial');
            // As operations.status, kept in step; step is where the work is.
            $table->string('state', 10)->default('planned');
            $table->string('step', 10)->default('taken');
            $table->foreignUuid('party_id')->constrained('parties');
            // It came back: the ticket of the first time.
            $table->uuid('parent_id')->nullable();
            // Within the days of the repair: nothing is charged unless somebody types a sum.
            $table->boolean('free')->default(false);
            // Days in Dhaka.
            $table->date('taken_on');
            $table->date('due_on')->nullable();
            $table->string('kind', 12);
            $table->string('model', 80);
            $table->string('colour', 30)->nullable();
            // IMEI or serial, cleaned; only the last four some months after the ticket is closed.
            $table->string('imei', 40)->nullable();
            $table->foreignUuid('fault_id')->nullable()->constrained('repair_faults')->nullOnDelete();
            $table->string('fault', 300)->nullable();
            // marks: list of scratch, glass, dent; on: yes, no or not known.
            $table->jsonb('look');
            $table->string('look_words', 200)->nullable();
            // sim, memory, cover, charger => kept or given (back at once).
            $table->jsonb('came');
            $table->string('came_words', 120)->nullable();
            // What was told, for everything; null = after a look at it.
            $table->bigInteger('price_paisa')->nullable();
            $table->boolean('needs_yes')->default(false);
            $table->date('agreed_on')->nullable();
            $table->string('agreed_how', 10)->nullable();
            $table->string('worker_name', 60)->nullable();
            $table->foreignUuid('worker_party_id')->nullable()->constrained('parties')->nullOnDelete();
            $table->string('found', 500)->nullable();
            // fixed or failed, once it is ready.
            $table->string('outcome', 10)->nullable();
            $table->string('fail_reason', 200)->nullable();
            // Of the repair: days agreed (null = those of the shop), and until when once it was handed back.
            $table->unsignedSmallInteger('warranty_days')->nullable();
            $table->date('warranty_until')->nullable();
            $table->timestampTz('ready_at')->nullable();
            $table->timestampTz('delivered_at')->nullable();
            // Ready and not collected: when he was told last.
            $table->date('told_on')->nullable();
            $table->string('notes', 500)->nullable();
            $table->string('cancel_reason', 200)->nullable();
            $table->timestampTz('cancelled_at')->nullable();
            $table->uuid('form_key');
            $table->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['business_id', 'serial']);
            $table->unique(['business_id', 'form_key']);
            $table->index(['business_id', 'state', 'due_on']);
            $table->index(['business_id', 'step']);
            $table->index(['business_id', 'taken_on']);
            $table->index(['business_id', 'imei']);
            $table->index(['party_id', 'taken_on']);
        });

        Schema::table('repair_tickets', function (Blueprint $table) {
            $table->foreign('parent_id')->references('id')->on('repair_tickets')->nullOnDelete();
        });

        Schema::create('repair_parts', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('ticket_id')->constrained('repair_tickets')->cascadeOnDelete();
            $table->foreignUuid('business_id')->constrained('businesses')->cascadeOnDelete();
            // Null = in words: not out of the stock.
            $table->foreignUuid('item_id')->nullable()->constrained('items');
            $table->string('name', 120);
            $table->decimal('qty', 12, 3);
            // For one; null = the price of the list, or not known yet.
            $table->bigInteger('rate_paisa')->nullable();
            $table->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['business_id', 'item_id']);
            $table->index('ticket_id');
        });

        Schema::create('repair_moves', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('ticket_id')->constrained('repair_tickets')->cascadeOnDelete();
            $table->foreignUuid('business_id')->constrained('businesses')->cascadeOnDelete();
            $table->string('from_step', 10);
            $table->string('to_step', 10);
            // What the ticket had before, so that one press takes it back.
            $table->jsonb('before');
            $table->foreignUuid('made_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('made_at');
            $table->timestampTz('undone_at')->nullable();

            $table->index(['ticket_id', 'made_at']);
        });

        Schema::create('repair_bills', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('ticket_id')->constrained('repair_tickets')->cascadeOnDelete();
            $table->foreignUuid('business_id')->constrained('businesses')->cascadeOnDelete();
            // Null = nothing to pay and nothing out of the stock.
            $table->foreignUuid('voucher_id')->nullable()->constrained('vouchers')->nullOnDelete();
            $table->string('state', 10)->default('open');
            $table->date('given_on');
            // Work, or the fee for looking when it was not repaired.
            $table->bigInteger('work_paisa')->default(0);
            $table->uuid('form_key');
            $table->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('reversed_at')->nullable();
            $table->timestamps();

            $table->unique(['business_id', 'form_key']);
            $table->unique('voucher_id');
        });

        // Handed back once at a time.
        DB::statement("CREATE UNIQUE INDEX repair_bills_one ON repair_bills (ticket_id) WHERE state = 'open'");
    }

    public function down(): void
    {
        Schema::dropIfExists('repair_bills');
        Schema::dropIfExists('repair_moves');
        Schema::dropIfExists('repair_parts');
        Schema::dropIfExists('repair_tickets');
    }
};
