<?php

namespace App\Modules\ServiceBills\Support;

use App\Modules\Commission\Support\CommissionNotices;
use App\Modules\Commission\Support\SellerLedger;
use App\Modules\ServiceBills\Models\MonthFee;
use App\Modules\ServiceBookings\Models\ServiceBooking;
use App\Modules\ServiceCatalog\Support\ServiceSettings;
use App\Modules\ServiceProviders\Models\Provider;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * M81.14 The fee of a provider for a month, where the admin has switched it
 * on (monthly_fee_on, off at the start). On the 1st, for the month that
 * begins, from every provider that
 *
 *  - was let in before the month began and still is (paused or refused: no),
 *    with its business running and the part for services switched on;
 *  - does not rest on that day, or rests now but finished a job in the month
 *    before. HisabDali keeps no history of resting, so this stands for "did
 *    not rest the whole month".
 *
 * So whoever joins pays nothing for the rest of that month, and a fee that is
 * switched on counts from the next one. Once for each provider and month
 * (unique). Runs only on the 1st: a switch turned on later never reaches
 * back. Added by hand (batch 23).
 */
final class MonthlyFees
{
    /** @return int how many were charged */
    public static function run(): int
    {
        $today = CarbonImmutable::now('Asia/Dhaka')->startOfDay();
        $paisa = ServiceSettings::get('monthly_fee_on') ? (int) ServiceSettings::get('monthly_fee_paisa') : 0;

        if ($paisa < 1 || $today->day !== 1) {
            return 0;
        }

        $done = 0;
        $ids = Provider::query()->seen()->where('decided_at', '<', $today->utc())
            ->where(fn (Builder $q) => $q->where('resting', false)->orWhereExists(fn ($b) => $b->from('service_bookings')->whereColumn('service_bookings.service_provider_id', 'service_providers.id')
                ->whereNull('service_bookings.parent_id')->whereNull('service_bookings.service_contract_id')->where('service_bookings.state', ServiceBooking::DONE)->where('service_bookings.done_at', '>=', $today->subMonth()->utc())->where('service_bookings.done_at', '<', $today->utc())))
            ->whereNotExists(fn ($q) => $q->from('service_month_fees')->whereColumn('service_month_fees.service_provider_id', 'service_providers.id')->where('month', $today->toDateString()))
            ->orderBy('id')->pluck('id');

        foreach ($ids as $id) {
            try {
                $done += self::one((string) $id, $today, $paisa) ? 1 : 0;
            } catch (Throwable $e) {
                Log::warning('service_month_fees failed', ['provider' => (string) $id, 'error' => $e->getMessage()]);
            }
        }

        return $done;
    }

    private static function one(string $providerId, CarbonImmutable $month, int $paisa): bool
    {
        return DB::transaction(function () use ($providerId, $month, $paisa) {
            $provider = Provider::query()->whereKey($providerId)->lockForUpdate()->with('business')->firstOrFail();

            if (! $provider->isActive() || MonthFee::query()->where('service_provider_id', $providerId)->where('month', $month->toDateString())->exists()) {
                return false;
            }

            (new MonthFee)->forceFill(['service_provider_id' => $providerId, 'business_id' => $provider->business_id, 'month' => $month->toDateString(), 'amount_paisa' => $paisa, 'created_at' => now()])->save();
            SellerLedger::monthly((string) $provider->business_id, $paisa, $month->format('m-Y'));
            CommissionNotices::tell($provider->business, 'monthly_fee', $month->format('Y-m'), ['amount' => $paisa, 'month' => fn (string $locale) => __('seller_dues.months', [], $locale)[$month->month - 1]]);

            return true;
        });
    }
}
