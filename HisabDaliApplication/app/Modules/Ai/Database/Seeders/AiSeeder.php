<?php

namespace App\Modules\Ai\Database\Seeders;

use App\Modules\Ai\Support\AiPrompts;
use Illuminate\Database\Seeder;

/**
 * M36.01 AI platform data. Added by hand: the starting prompt of each AI
 * feature (entry_draft and photo_draft v1, in Bangla; AiPrompts::STARTING), active,
 * only when the feature has no version yet, so it is safe to run again and
 * never undoes an admin's versions. No AI service, model or key is seeded:
 * the provider is chosen on the server (HISAB_AI_PROVIDER, default the
 * offline fake; the HTTP adapter reads HISAB_AI_URL, HISAB_AI_KEY and
 * HISAB_AI_MODEL). Limits start from the defaults in AiSettings.
 */
class AiSeeder extends Seeder
{
    public function run(): void
    {
        AiPrompts::ensureStarting();
    }
}
