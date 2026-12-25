<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * M55.01 Who lives in what is let, from a day to a day, and the papers of
 * the person (batch 33). The person is a party of M10 with the role tenant.
 * Words, NID, who to call and the pictures are encrypted. No rent and no
 * advance stands here: they come with the agreement (M55.02). Made with
 * "php artisan hisab:crud rent_tenants", then edited by hand; written by
 * App\Modules\Tenants only.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('rent_tenancies', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('business_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('unit_id')->constrained('rent_units', 'asset_id')->cascadeOnDelete();
            // Not deleted with the party: M10 says "in use" instead, so no picture is left behind without its row.
            $table->foreignUuid('party_id')->constrained('parties');
            $table->date('from_on');
            // The last day; empty = still there.
            $table->date('until_on')->nullable();
            // How many people live there: a number, no names.
            $table->smallInteger('people')->nullable();
            // As the unit says: more than one tenant at a time.
            $table->boolean('shared')->default(false);
            // Encrypted: words, words at the end.
            $table->text('data_enc')->nullable();
            $table->uuid('form_key')->nullable();
            $table->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['business_id', 'party_id']);
            $table->index('unit_id');
            $table->unique(['business_id', 'form_key']);
        });

        Schema::create('rent_tenant_papers', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('business_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('party_id')->constrained('parties');
            $table->text('nid_enc')->nullable();
            $table->string('nid_last4', 4)->nullable();
            $table->text('emergency_mobile_enc')->nullable();
            $table->string('emergency_mobile_last4', 4)->nullable();
            // Encrypted: name and relation of who to call.
            $table->text('data_enc')->nullable();
            // Encrypted files on the private disk.
            $table->string('photo_path', 200)->nullable();
            $table->string('nid_front_path', 200)->nullable();
            $table->string('nid_back_path', 200)->nullable();
            $table->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['business_id', 'party_id']);
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE rent_tenancies ADD CONSTRAINT rent_tenancies_check CHECK (until_on IS NULL OR until_on >= from_on)');
            DB::statement('CREATE UNIQUE INDEX rent_tenancies_one_unique ON rent_tenancies (unit_id) WHERE until_on IS NULL AND NOT shared');
            DB::statement('CREATE UNIQUE INDEX rent_tenancies_person_unique ON rent_tenancies (unit_id, party_id) WHERE until_on IS NULL');
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('rent_tenant_papers');
        Schema::dropIfExists('rent_tenancies');
    }
};
