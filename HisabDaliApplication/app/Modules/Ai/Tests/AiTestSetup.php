<?php

namespace App\Modules\Ai\Tests;

use App\Models\Business;
use App\Models\BusinessModule;
use App\Models\User;
use App\Modules\Ai\Support\AiGateway;
use App\Modules\Ai\Support\AiPrompts;
use App\Modules\Ai\Support\AiSettings;
use App\Modules\Ai\Support\FakeProvider;
use App\Modules\Privacy\Support\Consents;
use App\Modules\Reports\Support\ModuleSwitch;
use Illuminate\Support\Facades\Cache;

/**
 * Shared set-up of the AI tests (M36.01, M36.07). Added by hand. Only the
 * offline FakeProvider is ever used; no network call is made.
 */
trait AiTestSetup
{
    protected function aiSetUp(): void
    {
        $this->withoutVite();
        config(['hisabdali.ai.provider' => 'fake']);
        AiSettings::fake([]);
        FakeProvider::reset();
        AiGateway::useProvider(null);
        AiGateway::resetCircuit();
        Cache::flush();
        AiPrompts::ensureStarting();
        ModuleSwitch::flush();
    }

    protected function aiTearDown(): void
    {
        AiSettings::flush();
        FakeProvider::reset();
        AiGateway::useProvider(null);
    }

    /** Switch the AI module (M36) on for the business. */
    protected function enableAi(Business $business, bool $on = true): void
    {
        BusinessModule::query()->updateOrCreate(['business_id' => $business->getKey(), 'module' => 'M36'], ['enabled' => $on]);
        ModuleSwitch::flush();
    }

    /** The person agrees to AI processing (FR-M26.04-07). */
    protected function consentAi(User $user): void
    {
        Consents::setOptional($user, 'ai_processing', true, 'web');
    }

    /**
     * A signed-in owner whose business has AI on and who has agreed to AI.
     *
     * @return array{user: User, business: Business}
     */
    protected function aiOwner(): array
    {
        $owner = $this->signInOwner();
        $this->enableAi($owner['business']);
        $this->consentAi($owner['user']);

        return $owner;
    }
}
