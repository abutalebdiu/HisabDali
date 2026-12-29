<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * M77.05 How the papers of a test were handed over (a fixed list, no name),
 * and the SMS "your papers are ready": which bill, which kind, whether it
 * went. No mobile, no name, no test and no text. Written by
 * App\Modules\DiagReady only. Added by hand (batch 45).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('diag_bill_lines', function (Blueprint $table) {
            // self (the patient), slip (somebody else who showed the receipt)
            $table->string('handed_how', 10)->nullable();
            $table->index(['business_id', 'handed_at']);
        });

        // Rows are only there when this was rolled back before.
        DB::table('diag_bill_lines')->whereNotNull('handed_at')->update(['handed_how' => 'self']);

        Schema::create('diag_messages', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('business_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('bill_id')->constrained('diag_bills')->cascadeOnDelete();
            // ready (all of the bill), part (some of it, by hand only), again (not collected after some days)
            $table->string('kind', 10);
            $table->boolean('by_itself')->default(false);
            // sending, sent, failed
            $table->string('state', 10);
            $table->uuid('sms_message_id')->nullable();
            $table->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            // The row is taken before the SMS goes: each kind once for a bill.
            $table->unique(['bill_id', 'kind'], 'diag_messages_once');
            $table->index(['business_id', 'created_at']);
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement("ALTER TABLE diag_bill_lines ADD CONSTRAINT diag_bill_lines_handed_check CHECK ((handed_at IS NULL) = (handed_how IS NULL) AND (handed_how IS NULL OR handed_how IN ('self', 'slip')))");
            DB::statement("ALTER TABLE diag_messages ADD CONSTRAINT diag_messages_words_check CHECK (kind IN ('ready', 'part', 'again') AND state IN ('sending', 'sent', 'failed'))");
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('diag_messages');

        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE diag_bill_lines DROP CONSTRAINT IF EXISTS diag_bill_lines_handed_check');
        }

        Schema::table('diag_bill_lines', function (Blueprint $table) {
            $table->dropIndex(['business_id', 'handed_at']);
            $table->dropColumn('handed_how');
        });
    }
};
