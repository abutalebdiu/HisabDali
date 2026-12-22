<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * M79.01 People who work for pay: one row on top of a party (name and mobile
 * are the party's), and what happened to each (joined, on leave, back, left).
 * Written only by App\Modules\Hr\Support\Employees. Added by hand (batch 18).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('employees', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('business_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('party_id')->constrained('parties');
            // The person's own login in this business; a business can have employees without one.
            $table->foreignUuid('membership_id')->nullable()->unique()->constrained('memberships')->nullOnDelete();
            // E-0001 in this business.
            $table->string('number', 20);
            $table->foreignUuid('post_id')->nullable()->constrained('hr_posts');
            $table->foreignUuid('section_id')->nullable()->constrained('hr_posts');
            // Empty = the business's main shift.
            $table->foreignUuid('shift_id')->nullable()->constrained('hr_shifts');
            $table->date('joined_on');
            // How they are paid; the amounts come with M79.04.
            $table->string('pay_kind', 12);
            $table->string('state', 10)->default('working');
            $table->date('left_on')->nullable();
            $table->string('left_reason', 200)->nullable();
            // Spans away between leaving and working here again: [["2026-03-01", "2026-05-14"], …].
            $table->jsonb('away')->default('[]');
            $table->string('emergency_name', 100)->nullable();
            $table->string('emergency_relation', 40)->nullable();
            // Encrypted (App\Support\Security\EncryptsSensitive).
            $table->text('emergency_mobile_enc')->nullable();
            $table->string('emergency_mobile_last4', 4)->nullable();
            $table->text('nid_enc')->nullable();
            $table->char('nid_hash', 64)->nullable();
            $table->string('nid_last4', 4)->nullable();
            // A file on the private disk, encrypted.
            $table->string('photo_path', 200)->nullable();
            $table->string('note', 500)->nullable();
            $table->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['business_id', 'party_id']);
            $table->unique(['business_id', 'number']);
            $table->index(['business_id', 'state']);
            $table->index(['business_id', 'nid_hash']);
        });

        Schema::create('employee_steps', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('business_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('employee_id')->constrained('employees')->cascadeOnDelete();
            $table->string('action', 20);
            $table->date('on_day');
            $table->string('note', 200)->nullable();
            $table->foreignUuid('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('created_at');

            $table->index(['employee_id', 'created_at']);
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement("ALTER TABLE employees ADD CONSTRAINT employees_state_check CHECK (state IN ('working', 'on_leave', 'left') AND (state = 'left') = (left_on IS NOT NULL) AND (left_on IS NULL OR left_on >= joined_on))");
            DB::statement("ALTER TABLE employees ADD CONSTRAINT employees_pay_kind_check CHECK (pay_kind IN ('monthly', 'daily', 'hourly', 'piece', 'commission'))");
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('employee_steps');
        Schema::dropIfExists('employees');
    }
};
