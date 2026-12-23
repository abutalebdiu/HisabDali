<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/** M81.10 What HisabDali looks at before a provider goes to somebody's home: a photo, police clearance, the trade licence, and the skill for each kind of service. Written only by ServiceProviders\Support\ProviderChecks. Added by hand (batch 23). */
return new class extends Migration
{
    /** Providers let in before there were checks have so many days; an admin can give more (ProviderRules grace_days is for later changes of the rules). */
    private const DAYS = 60;

    public function up(): void
    {
        Schema::table('service_providers', function (Blueprint $table) {
            // Until this day what is missing stops nobody who was let in under easier rules; null = no such time.
            $table->date('grace_until')->nullable();
            // The provider was told that the day is near.
            $table->timestamp('grace_told_at')->nullable();
            // The provider ticked it: the photo stands on the public page too. A buyer sees it after the provider confirmed in any case.
            $table->boolean('photo_public')->default(false);
            // Which text of /services/provider-terms the owner agreed to, and when.
            $table->string('terms_version', 20)->nullable();
            $table->timestamp('terms_at')->nullable();
            $table->foreignUuid('terms_by')->nullable()->constrained('users')->nullOnDelete();
        });

        Schema::create('service_provider_papers', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('service_provider_id')->constrained('service_providers')->cascadeOnDelete();
            // face (one technician), front (a shop), police, trade.
            $table->string('kind', 10);
            // waiting, passed, refused, replaced (a newer one passed, or the provider took it back).
            $table->string('state', 10)->default('waiting');
            // The number on the paper, encrypted (EncryptsSensitive); goes with the picture.
            $table->text('number_enc')->nullable();
            $table->date('issued_on')->nullable();
            // Encrypted on the private disk; null once the picture was deleted.
            $table->string('file_path', 200)->nullable();
            // Why it was refused: a key of a fixed list, and words for the provider.
            $table->string('reason', 20)->nullable();
            $table->string('note', 500)->nullable();
            $table->foreignUuid('sent_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('sent_at');
            $table->foreignUuid('decided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('decided_at')->nullable();
            // The day the picture and the number go; null = it stays, or it is gone.
            $table->date('purge_on')->nullable();
            // The provider was asked for a newer one.
            $table->timestamp('asked_at')->nullable();
            $table->timestamps();

            $table->index(['service_provider_id', 'kind', 'sent_at']);
            $table->index(['state', 'sent_at']);
            $table->index('purge_on');
        });

        Schema::create('service_provider_skills', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('service_provider_id')->constrained('service_providers')->cascadeOnDelete();
            $table->foreignUuid('service_category_id')->constrained('service_categories')->cascadeOnDelete();
            // old: offered before the check was needed, nobody looked yet; passed; failed. No row = waits for a check.
            $table->string('state', 10);
            // phone, met or work (the work itself was seen).
            $table->string('how', 10)->nullable();
            // The provider reads it.
            $table->string('note', 500)->nullable();
            $table->foreignUuid('checked_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('checked_at')->nullable();
            $table->timestamps();

            $table->unique(['service_provider_id', 'service_category_id']);
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement("ALTER TABLE service_provider_papers ADD CONSTRAINT service_provider_papers_check CHECK (kind IN ('face', 'front', 'police', 'trade') AND state IN ('waiting', 'passed', 'refused', 'replaced') AND (kind <> 'police' OR issued_on IS NOT NULL))");
            DB::statement("ALTER TABLE service_provider_skills ADD CONSTRAINT service_provider_skills_check CHECK (state IN ('old', 'passed', 'failed') AND (state = 'old' OR (how IN ('phone', 'met', 'work') AND checked_at IS NOT NULL)))");
            DB::statement("CREATE UNIQUE INDEX service_provider_papers_waiting ON service_provider_papers (service_provider_id, kind) WHERE state = 'waiting'");
            DB::statement("CREATE UNIQUE INDEX service_provider_papers_passed ON service_provider_papers (service_provider_id, kind) WHERE state = 'passed'");
        }

        // Nobody who works already is switched off by this: their kinds count as "not checked yet" and stay open until the day the admin sees.
        $now = now();
        DB::table('service_providers')->whereIn('state', ['active', 'paused'])->update(['grace_until' => $now->copy()->timezone('Asia/Dhaka')->addDays(self::DAYS)->toDateString()]);
        $rows = DB::table('service_offers as o')->join('service_items as i', 'i.id', '=', 'o.service_item_id')->join('service_providers as p', 'p.id', '=', 'o.service_provider_id')
            ->whereIn('p.state', ['active', 'paused'])->distinct()->orderBy('p.id')->orderBy('i.service_category_id')->get(['p.id as provider', 'i.service_category_id as category']);

        foreach ($rows->chunk(500) as $some) {
            DB::table('service_provider_skills')->insert($some->map(fn ($r) => ['id' => (string) Str::uuid7(), 'service_provider_id' => $r->provider, 'service_category_id' => $r->category, 'state' => 'old', 'created_at' => $now, 'updated_at' => $now])->values()->all());
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('service_provider_skills');
        Schema::dropIfExists('service_provider_papers');
        Schema::table('service_providers', function (Blueprint $table) {
            $table->dropConstrainedForeignId('terms_by');
            $table->dropColumn(['grace_until', 'grace_told_at', 'photo_public', 'terms_version', 'terms_at']);
        });
    }
};
