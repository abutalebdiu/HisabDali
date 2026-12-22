<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * M20.01 Complaints. complaints is one complaint: about one seller's part of
 * an online order, or about something else (then no seller). waits_on says
 * who must answer next while it is open, due_by by when it has to be settled
 * (the admin's hours) and late_at that it was not. complaint_messages is
 * what everybody wrote and did; it is only added to. complaint_photos are
 * private files. Added by hand (batch 15).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('complaints', function (Blueprint $table) {
            $table->uuid('id')->primary();
            // CT-26-000001, one series for all of HisabDali.
            $table->string('number', 20)->unique();
            // The seller it is about; none for a complaint about something else.
            $table->foreignUuid('business_id')->nullable()->constrained('businesses')->restrictOnDelete();
            $table->foreignUuid('seller_order_id')->nullable()->constrained('seller_orders')->restrictOnDelete();
            // Whose it is: the account, or for a visitor the order's own browser (OrderAccess).
            $table->foreignUuid('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('person_name', 100);
            $table->string('person_mobile', 20);
            $table->string('kind', 20);
            $table->string('state', 10)->default('open');
            $table->string('waits_on', 10)->nullable();
            $table->timestamp('waits_since')->nullable();
            $table->timestamp('opened_at');
            $table->timestamp('due_by');
            $table->timestamp('late_at')->nullable();
            // The admin who looks after it, and since when HisabDali looks at it at all.
            $table->foreignUuid('taken_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('support_since')->nullable();
            $table->string('result', 20)->nullable();
            $table->string('result_note', 500)->nullable();
            $table->timestamp('closed_at')->nullable();
            $table->string('closed_by', 10)->nullable();
            $table->unsignedSmallInteger('reopened')->default(0);
            $table->timestamps();

            $table->index(['business_id', 'state', 'opened_at']);
            $table->index(['state', 'waits_on', 'due_by']);
            $table->index('user_id');
            $table->index('seller_order_id');
        });

        Schema::create('complaint_messages', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('complaint_id')->constrained('complaints')->cascadeOnDelete();
            $table->unsignedInteger('message_no');
            $table->string('side', 10);
            $table->foreignUuid('user_id')->nullable()->constrained('users')->nullOnDelete();
            // What was done with it: opened, wrote, asked_help, taken, note, decided, solved, reopened, late, passed_on, fell_silent.
            $table->string('action', 20);
            $table->text('body')->nullable();
            $table->timestamp('created_at');

            $table->unique(['complaint_id', 'message_no']);
        });

        Schema::create('complaint_photos', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('complaint_id')->constrained('complaints')->cascadeOnDelete();
            $table->foreignUuid('complaint_message_id')->constrained('complaint_messages')->cascadeOnDelete();
            $table->string('path', 200);
            $table->timestamp('created_at');

            $table->index('complaint_message_id');
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement("ALTER TABLE complaints ADD CONSTRAINT complaints_state_check CHECK (state IN ('open', 'solved', 'decided'))");
            DB::statement("ALTER TABLE complaints ADD CONSTRAINT complaints_waits_check CHECK ((state = 'open') = (waits_on IS NOT NULL) AND (waits_on IS NULL OR waits_on IN ('buyer', 'seller', 'support')))");
            DB::statement("ALTER TABLE complaints ADD CONSTRAINT complaints_closed_check CHECK ((state = 'open') = (closed_at IS NULL) AND (closed_by IS NULL OR closed_by IN ('buyer', 'support', 'system')))");
            DB::statement('ALTER TABLE complaints ADD CONSTRAINT complaints_order_check CHECK (seller_order_id IS NULL OR business_id IS NOT NULL)');
            DB::statement("ALTER TABLE complaint_messages ADD CONSTRAINT complaint_messages_side_check CHECK (side IN ('buyer', 'seller', 'support', 'system'))");
            // One open complaint about an order at a time, also when a page is sent twice at once.
            DB::statement("CREATE UNIQUE INDEX complaints_open_unique ON complaints (seller_order_id) WHERE state = 'open' AND seller_order_id IS NOT NULL");
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('complaint_photos');
        Schema::dropIfExists('complaint_messages');
        Schema::dropIfExists('complaints');
    }
};
