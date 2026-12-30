<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** M10.05 The short links to one party's account that go in an SMS (/h/{code}). Only a hash of the code is kept. Added by hand (batch 50). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('party_statement_links', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('business_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('party_id')->constrained('parties')->cascadeOnDelete();
            $table->char('code_hash', 64)->unique();
            $table->timestamp('expires_at')->index();
            $table->timestamp('stopped_at')->nullable();
            $table->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['business_id', 'party_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('party_statement_links');
    }
};
