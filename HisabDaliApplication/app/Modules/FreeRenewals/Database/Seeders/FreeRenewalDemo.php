<?php

namespace App\Modules\FreeRenewals\Database\Seeders;

use App\Models\Business;
use App\Modules\FreeProjects\Models\FreeProject;
use App\Modules\FreeRenewals\Models\FreeRenewal;
use App\Modules\FreeRenewals\Support\Renewals;
use Carbon\CarbonImmutable;
use Illuminate\Support\Str;

/** M47.05 Demo rows for "নকশা আইটি": a domain that ends soon, a hosting for later, both invented. Called by the demo seeder of the projects with the business open; safe to run again. Added by hand (batch 29). */
final class FreeRenewalDemo
{
    public static function fill(Business $business): void
    {
        $project = FreeProject::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->whereIn('state', FreeProject::OPEN)->orderBy('created_at')->orderBy('id')->first();

        if ($project === null || FreeRenewal::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->exists()) {
            return;
        }

        $today = CarbonImmutable::now('Asia/Dhaka');
        $row = fn (string $kind, string $name, int $days, array $more = []) => Renewals::add($business, $more + ['party_id' => (string) $project->party_id, 'project_id' => (string) $project->getKey(), 'kind' => $kind, 'name' => $name, 'payer' => FreeRenewal::US, 'ends_on' => $today->addDays($days)->toDateString(), 'months' => 12, 'notes' => 'নমুনা', 'form_key' => (string) Str::uuid()], (string) $business->owner_id);
        $row('domain', 'sample-shop.example', 12, ['price_minor' => 1800_00, 'price_currency' => 'BDT', 'cost_minor' => 12_00, 'cost_currency' => 'USD', 'provider' => 'নমুনা কোম্পানি']);
        $row('hosting', 'sample-shop.example', 140, ['payer' => FreeRenewal::CLIENT]);
    }
}
