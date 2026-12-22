<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** M19.05 People who carry goods for sellers: who they are, their private papers, where they work, and what was decided. Written only by Agents. Added by hand (batch 17). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('delivery_agents', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('user_id')->unique()->constrained('users')->cascadeOnDelete();
            // DA-00001; sellers and their books know an agent by the name and this number.
            $table->string('number', 20)->unique();
            $table->string('state', 10)->default('waiting');
            // The agent's own switch: no new work today.
            $table->boolean('resting')->default(false);
            // As on the NID.
            $table->string('name', 100);
            // Encrypted (App\Support\Security\EncryptsSensitive).
            $table->text('nid_enc')->nullable();
            $table->char('nid_hash', 64)->nullable()->index();
            $table->string('nid_last4', 4)->nullable();
            $table->text('birth_date_enc')->nullable();
            $table->string('relative_name', 100)->nullable();
            $table->text('relative_mobile_enc')->nullable();
            $table->string('relative_mobile_last4', 4)->nullable();
            $table->string('transport', 20);
            // sat … fri, and hours as 09:00.
            $table->jsonb('days');
            $table->string('from_time', 5);
            $table->string('to_time', 5);
            $table->string('note', 500)->nullable();
            $table->string('rules_version', 20)->nullable();
            $table->timestamp('agreed_at')->nullable();
            // Set by the admin when approving.
            $table->bigInteger('cash_limit_paisa')->default(0);
            $table->smallInteger('jobs_limit')->default(0);
            $table->timestamp('applied_at')->nullable();
            $table->timestamp('decided_at')->nullable();
            $table->foreignUuid('decided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('reason', 500)->nullable();
            $table->timestamps();

            $table->index(['state', 'applied_at']);
        });

        Schema::create('agent_zones', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('delivery_agent_id')->constrained('delivery_agents')->cascadeOnDelete();
            $table->string('district', 40);
            $table->string('upazila', 80);
            // Names of unions; empty = the whole upazila.
            $table->jsonb('unions');

            $table->unique(['delivery_agent_id', 'district', 'upazila']);
            $table->index(['district', 'upazila']);
        });

        Schema::create('agent_papers', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('delivery_agent_id')->constrained('delivery_agents')->cascadeOnDelete();
            $table->string('kind', 10);
            $table->string('file_path', 200);
            $table->string('mime', 60);
            $table->timestamp('created_at');

            $table->unique(['delivery_agent_id', 'kind']);
        });

        Schema::create('agent_steps', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('delivery_agent_id')->constrained('delivery_agents')->cascadeOnDelete();
            $table->string('action', 20);
            $table->string('side', 10);
            $table->string('note', 500)->nullable();
            $table->foreignUuid('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('created_at');

            $table->index(['delivery_agent_id', 'created_at']);
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement("ALTER TABLE delivery_agents ADD CONSTRAINT delivery_agents_state_check CHECK (state IN ('waiting', 'active', 'paused', 'stopped', 'refused') AND cash_limit_paisa >= 0 AND jobs_limit >= 0)");
            DB::statement("ALTER TABLE agent_papers ADD CONSTRAINT agent_papers_kind_check CHECK (kind IN ('photo', 'nid_front', 'nid_back'))");
            DB::statement("ALTER TABLE agent_steps ADD CONSTRAINT agent_steps_side_check CHECK (side IN ('agent', 'admin', 'system'))");
        }
    }

    public function down(): void
    {
        foreach (['agent_steps', 'agent_papers', 'agent_zones', 'delivery_agents'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
