<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * What people write on the website and send to HisabDali itself: the contact
 * page (PG-P10) and a wish for a service (PG-P33, until M81 is built).
 * site_message_notes is what the admins did with it. Added by hand (batch 20).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('site_messages', function (Blueprint $table) {
            $table->uuid('id')->primary();
            // MS-26-000001 for a message, SB-261225-0472 for a service.
            $table->string('number', 20)->unique();
            $table->string('kind', 10);
            $table->string('state', 10)->default('new');
            $table->foreignUuid('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('name', 100);
            $table->string('mobile', 20);
            $table->string('subject', 150);
            $table->text('body')->nullable();
            // A service: what, how many, where, when, how to pay.
            $table->jsonb('details')->default('{}');
            $table->string('locale', 5)->default('bn');
            $table->foreignUuid('taken_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('due_by');
            $table->timestamp('closed_at')->nullable();
            $table->timestamps();

            $table->index(['state', 'due_by']);
            $table->index(['mobile', 'created_at']);
            $table->index('user_id');
        });

        Schema::create('site_message_notes', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('site_message_id')->constrained('site_messages')->cascadeOnDelete();
            $table->foreignUuid('admin_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('state', 10);
            $table->string('note', 1000)->nullable();
            $table->timestamp('created_at');

            $table->index(['site_message_id', 'created_at']);
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement("ALTER TABLE site_messages ADD CONSTRAINT site_messages_kind_check CHECK (kind IN ('contact', 'service'))");
            DB::statement("ALTER TABLE site_messages ADD CONSTRAINT site_messages_state_check CHECK (state IN ('new', 'working', 'done', 'spam'))");
            DB::statement("ALTER TABLE site_messages ADD CONSTRAINT site_messages_details_check CHECK (jsonb_typeof(details) = 'object')");
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('site_message_notes');
        Schema::dropIfExists('site_messages');
    }
};
