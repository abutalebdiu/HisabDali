<?php

namespace App\Modules\MfsCommissions\Database\Seeders;

use App\Models\Business;
use App\Models\Voucher;
use App\Modules\MfsCommissions\Models\MfsCommissionRate;
use App\Modules\MfsCommissions\Models\MfsFloatRule;
use App\Modules\MfsCommissions\Support\RateBook;
use App\Modules\MfsCommissions\Support\Received;
use App\Modules\MfsFloats\Models\MfsFloat;
use Carbon\CarbonImmutable;
use Illuminate\Support\Str;

/** M65.03 Rates and a commission that came later for the নমুনা counter of MfsAgentDemoSeeder. Every figure is invented: no rate of a company. Added by hand (batch 39). */
final class MfsCommissionDemo
{
    public static function fill(Business $business, string $userId): void
    {
        $floats = MfsFloat::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->inUse()->where('kind', MfsFloat::AGENT)->get()->values();

        if ($floats->isEmpty()) {
            return;
        }

        $today = CarbonImmutable::parse(RateBook::today());

        if (! MfsCommissionRate::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->exists()) {
            foreach ($floats as $i => $float) {
                // The first comes at once, the second later; about the others he has not said anything yet.
                foreach ($i < 2 ? ['in', 'out'] : [] as $kind) {
                    RateBook::save($business, null, ['float_id' => (string) $float->getKey(), 'kind' => $kind, 'basis' => 'thousand', 'rate_ppm' => 2000 + 500 * $i, 'starts_on' => $today->subMonthsNoOverflow(3)->startOfMonth()->toDateString(), 'way' => $i === 0 ? MfsFloatRule::AT_ONCE : MfsFloatRule::LATER], $userId);
                }
            }
        }

        // The vouchers stay when only these tables were rolled back: then nothing is written twice.
        if ($floats->count() > 1 && ! Voucher::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->where('voucher_type', 'mfs_commission')->exists()) {
            $month = $today->subMonthNoOverflow();
            Received::write($business, ['float_id' => (string) $floats[1]->getKey(), 'account_id' => null, 'amount_paisa' => 850_00, 'from_on' => $month->startOfMonth()->toDateString(), 'to_on' => $month->endOfMonth()->toDateString(), 'came_on' => $today->toDateString(), 'key' => (string) Str::uuid(), 'again' => false], $userId);
        }
    }
}
