<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * M42.06 What a salon keeps about a customer besides the party: who and what
 * they usually choose, "take care" (health data, encrypted), whether SMS are
 * wanted (day, how and by whom it was asked) and short notes. Written only by
 * App\Modules\SalonCustomers\Support\Customers. Visits, bills and packages
 * stay where they are. Added by hand (batch 26).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('salon_customers', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('business_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('party_id')->constrained('parties')->cascadeOnDelete();
            $table->foreignUuid('usual_staff_id')->nullable()->constrained('salon_staff')->nullOnDelete();
            $table->foreignUuid('usual_service_id')->nullable()->constrained('salon_services')->nullOnDelete();
            // Health data ("skin reacts to ..."): optional, encrypted (SensitiveFields), never exported and never in the audit log.
            $table->text('care_enc')->nullable();
            $table->timestamp('care_at')->nullable();
            $table->foreignUuid('care_by')->nullable()->constrained('users')->nullOnDelete();
            // The customer agreed to SMS: when, how it was asked (spoken, paper, phone) and who wrote it down. Null = no SMS.
            $table->timestamp('sms_agreed_at')->nullable();
            $table->string('sms_how', 10)->nullable();
            $table->foreignUuid('sms_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('sms_ended_at')->nullable();
            $table->timestamps();

            $table->unique(['business_id', 'party_id']);
        });

        Schema::create('salon_customer_notes', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('business_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('party_id')->constrained('parties')->cascadeOnDelete();
            // colour, style, product, other
            $table->string('kind', 10);
            $table->string('body', 300);
            $table->date('day');
            $table->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['party_id', 'day']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('salon_customer_notes');
        Schema::dropIfExists('salon_customers');
    }
};
