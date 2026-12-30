<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** M81.16 Accounts of offices and institutions for booking services: the office, its places and people, requests that wait inside, paying monthly. Added by hand (batch 48). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('service_offices', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('name', 120);
            // office, school, hospital, mosque, factory, apartment, other.
            $table->string('kind', 12);
            // Trade licence or registration number: encrypted (SensitiveFields).
            $table->text('registration_no_enc')->nullable();
            // none, waiting, passed, refused. Without the check everything works but the mark and paying monthly.
            $table->string('paper_state', 8)->default('none');
            $table->string('paper_path', 200)->nullable();
            $table->timestamp('paper_sent_at')->nullable();
            $table->timestamp('paper_decided_at')->nullable();
            $table->foreignUuid('paper_decided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('paper_reason', 12)->nullable();
            $table->string('paper_note', 250)->nullable();
            $table->string('bin', 20)->nullable();
            // One of its people. A mobile number is never kept here: it is read from the account.
            $table->foreignUuid('contact_user_id')->nullable()->constrained('users')->nullOnDelete();
            // An own business in HisabDali of the one who tied it.
            $table->foreignUuid('business_id')->nullable()->constrained('businesses')->nullOnDelete();
            // Above this sum somebody has to approve; null = always.
            $table->bigInteger('approval_above_paisa')->nullable();
            // active, paused (by HisabDali), closed.
            $table->string('state', 8)->default('active');
            $table->string('state_why', 250)->nullable();
            $table->timestamp('closed_at')->nullable();
            $table->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['state', 'paper_state']);
        });

        Schema::create('service_office_places', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('service_office_id')->constrained('service_offices')->cascadeOnDelete();
            $table->string('label', 60);
            $table->string('district', 40);
            $table->string('upazila', 80);
            $table->string('address_line', 300);
            $table->foreignUuid('contact_user_id')->nullable()->constrained('users')->nullOnDelete();
            // Taken off the list; bookings keep it.
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->index(['service_office_id', 'is_active']);
        });

        Schema::create('service_office_people', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('service_office_id')->constrained('service_offices')->cascadeOnDelete();
            $table->foreignUuid('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->boolean('can_ask')->default(true);
            $table->boolean('can_approve')->default(false);
            $table->boolean('can_pay')->default(false);
            $table->boolean('can_manage')->default(false);
            // invited, active, left (themselves), removed.
            $table->string('state', 8)->default('invited');
            $table->foreignUuid('invited_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('invited_at');
            $table->timestamp('expires_at')->nullable();
            $table->timestamp('joined_at')->nullable();
            $table->timestamp('ended_at')->nullable();
            $table->timestamps();

            $table->index(['user_id', 'state']);
            $table->index(['service_office_id', 'state']);
        });

        Schema::create('service_office_requests', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('service_office_id')->constrained('service_offices')->cascadeOnDelete();
            $table->foreignUuid('service_office_place_id')->constrained('service_office_places')->cascadeOnDelete();
            $table->foreignUuid('asked_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignUuid('service_item_id')->constrained('service_items')->restrictOnDelete();
            $table->foreignUuid('service_option_id')->nullable()->constrained('service_options')->nullOnDelete();
            $table->foreignUuid('service_provider_id')->nullable()->constrained('service_providers')->nullOnDelete();
            $table->string('provider_name', 100);
            $table->smallInteger('quantity')->default(1);
            $table->date('day');
            $table->string('slot', 5);
            $table->timestamp('starts_at');
            $table->string('problem', 500)->nullable();
            $table->string('payment', 10)->default('cash');
            $table->string('reference', 60)->nullable();
            // Who is there: me (who asked) or place (its contact); read from the account when it is booked.
            $table->string('at_door', 5)->default('place');
            // What it would cost when it was asked, as far as it is known; null = only seen on the spot.
            $table->bigInteger('estimate_paisa')->nullable();
            $table->bigInteger('visit_paisa')->nullable();
            // Pictures on the private disk; they go over to the booking.
            $table->jsonb('photos')->default('[]');
            // waiting, booked, refused, taken_back, lapsed.
            $table->string('state', 10)->default('waiting');
            $table->foreignUuid('answered_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('answered_at')->nullable();
            $table->string('answer_why', 250)->nullable();
            $table->foreignUuid('service_booking_id')->nullable()->constrained('service_bookings')->nullOnDelete();
            $table->uuid('form_key')->unique();
            $table->timestamps();

            $table->index(['service_office_id', 'state', 'created_at']);
            $table->index(['state', 'starts_at']);
        });

        Schema::create('service_office_terms', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('service_office_id')->constrained('service_offices')->cascadeOnDelete();
            $table->foreignUuid('business_id')->constrained('businesses')->cascadeOnDelete();
            // offered by the provider, on when the office says yes, off by either.
            $table->string('state', 8)->default('offered');
            // How much may be open at a time; a bill over it is paid as usual.
            $table->bigInteger('limit_paisa');
            // The day of the following month on which it is paid.
            $table->smallInteger('pay_day');
            $table->foreignUuid('offered_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignUuid('agreed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('agreed_at')->nullable();
            $table->timestamps();

            $table->unique(['service_office_id', 'business_id']);
            $table->index(['business_id', 'state']);
        });

        Schema::create('service_office_payments', function (Blueprint $table) {
            $table->uuid('id')->primary();
            // OM-27-000001, one receipt for several bills of one provider.
            $table->string('number', 24)->unique();
            $table->foreignUuid('service_office_id')->constrained('service_offices')->restrictOnDelete();
            $table->foreignUuid('business_id')->nullable()->constrained('businesses')->nullOnDelete();
            $table->string('provider_name', 100);
            $table->string('method', 10);
            $table->bigInteger('amount_paisa');
            $table->string('reference', 60)->nullable();
            $table->foreignUuid('taken_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('taken_at');
            $table->timestamp('undone_at')->nullable();
            $table->foreignUuid('undone_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('undone_why', 250)->nullable();
            $table->uuid('form_key')->unique();

            $table->index(['service_office_id', 'taken_at']);
            $table->index(['business_id', 'service_office_id']);
        });

        Schema::create('service_office_entries', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('service_bill_id')->unique()->constrained('service_bills')->cascadeOnDelete();
            $table->foreignUuid('service_office_id')->constrained('service_offices')->cascadeOnDelete();
            $table->foreignUuid('business_id')->constrained('businesses')->cascadeOnDelete();
            // The expense in the office's own books; taken back there, it can be written again.
            $table->foreignUuid('voucher_id')->nullable()->constrained('vouchers')->nullOnDelete();
            $table->bigInteger('amount_paisa');
            $table->foreignUuid('written_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('written_at');
        });

        Schema::table('service_bookings', function (Blueprint $table) {
            $table->foreignUuid('service_office_id')->nullable()->constrained('service_offices')->nullOnDelete();
            $table->foreignUuid('office_place_id')->nullable()->constrained('service_office_places')->nullOnDelete();
            // user_id goes on to somebody else of the office when this person leaves; this one stays.
            $table->foreignUuid('office_asked_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('office_reference', 60)->nullable();
            $table->index(['service_office_id', 'created_at']);
        });

        Schema::table('service_bills', function (Blueprint $table) {
            // The day it was agreed to be paid on, when an office pays this provider monthly.
            $table->date('pay_by')->nullable();
            $table->timestamp('pay_reminded_at')->nullable();
        });

        Schema::table('service_bill_payments', function (Blueprint $table) {
            $table->foreignUuid('service_office_payment_id')->nullable()->constrained('service_office_payments')->restrictOnDelete();
            $table->index('service_office_payment_id');
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement("ALTER TABLE service_offices ADD CONSTRAINT service_offices_check CHECK (kind IN ('office', 'school', 'hospital', 'mosque', 'factory', 'apartment', 'other') AND paper_state IN ('none', 'waiting', 'passed', 'refused') AND state IN ('active', 'paused', 'closed') AND (approval_above_paisa IS NULL OR approval_above_paisa >= 0))");
            DB::statement("ALTER TABLE service_office_people ADD CONSTRAINT service_office_people_check CHECK (state IN ('invited', 'active', 'left', 'removed') AND (can_ask OR can_approve OR can_pay OR can_manage))");
            DB::statement("CREATE UNIQUE INDEX service_office_people_once ON service_office_people (service_office_id, user_id) WHERE state IN ('invited', 'active')");
            DB::statement("ALTER TABLE service_office_requests ADD CONSTRAINT service_office_requests_check CHECK (state IN ('waiting', 'booked', 'refused', 'taken_back', 'lapsed'))");
            DB::statement("ALTER TABLE service_office_terms ADD CONSTRAINT service_office_terms_check CHECK (state IN ('offered', 'on', 'off') AND limit_paisa > 0 AND pay_day BETWEEN 1 AND 28)");
            DB::statement("ALTER TABLE service_office_payments ADD CONSTRAINT service_office_payments_check CHECK (method IN ('cash', 'bkash', 'nagad') AND amount_paisa > 0)");
        }
    }

    public function down(): void
    {
        Schema::table('service_bill_payments', fn (Blueprint $table) => $table->dropConstrainedForeignId('service_office_payment_id'));
        Schema::table('service_bills', fn (Blueprint $table) => $table->dropColumn(['pay_by', 'pay_reminded_at']));
        Schema::table('service_bookings', function (Blueprint $table) {
            foreach (['service_office_id', 'office_place_id', 'office_asked_by'] as $column) {
                $table->dropConstrainedForeignId($column);
            }
            $table->dropColumn('office_reference');
        });

        foreach (['service_office_entries', 'service_office_payments', 'service_office_terms', 'service_office_requests', 'service_office_people', 'service_office_places', 'service_offices'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
