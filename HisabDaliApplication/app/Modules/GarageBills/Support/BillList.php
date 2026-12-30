<?php

namespace App\Modules\GarageBills\Support;

use App\Models\Business;
use App\Models\Voucher;
use App\Modules\GarageBills\Models\GarageBill;
use App\Modules\GarageJobs\Models\GarageJob;
use App\Modules\GarageVehicles\Support\Vehicles;
use App\Support\BanglaInput;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/** M84.03 The lists of the page of bills: ready and not billed, billed and owed, all by day; found by the number of the vehicle, the customer or the number of the card. Reads only. Added by hand (batch 47). */
final class BillList
{
    public const TABS = ['ready', 'owed', 'all'];

    public const PER_PAGE = 30;

    /** Bills looked through for what is still owed. */
    public const OWED_MAX = 1000;

    /** Jobs that wait for a bill, the one that waits longest first. @return Builder<GarageJob> */
    public static function ready(Business $business): Builder
    {
        return GarageJob::query()->withoutGlobalScope('business')->where('garage_jobs.business_id', $business->getKey())->where('step', GarageJob::READY)
            ->whereNotExists(fn ($q) => $q->selectRaw('1')->from('garage_bills as b')->whereColumn('b.job_id', 'garage_jobs.id')->where('b.state', GarageBill::OPEN))->orderBy('ready_at')->orderBy('serial');
    }

    /** Bills that stand, the newest first. @return Builder<GarageBill> */
    public static function bills(Business $business): Builder
    {
        return GarageBill::query()->withoutGlobalScope('business')->where('garage_bills.business_id', $business->getKey())->where('garage_bills.state', GarageBill::OPEN)->orderByDesc('given_on')->orderByDesc('created_at');
    }

    /** Bills that something is left on, the oldest first. @return Collection<int, array{bill: GarageBill, money: array<string, mixed>}> */
    public static function owed(Business $business): Collection
    {
        $bills = self::bills($business)->reorder('given_on')->orderBy('created_at')->whereIn('voucher_id', Voucher::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->where('voucher_type', 'sale')->where('status', Voucher::POSTED)->whereColumn('paid_paisa', '<', 'total_paisa')->select('id'))
            ->with('job')->limit(self::OWED_MAX)->get();
        $money = JobMoney::figuresOf($business, $bills->pluck('job'));

        return $bills->map(fn (GarageBill $b) => ['bill' => $b, 'money' => $money[(string) $b->job_id]])->filter(fn (array $r) => $r['money']['due'] > 0)->values()->toBase();
    }

    /** @template T of Builder @param T $query with garage_jobs in it, or a query of bills @return T */
    public static function matching(Builder $query, Business $business, string $words): Builder
    {
        $vehicles = Vehicles::search($business, $words, 100)->modelKeys();
        $number = preg_replace('/\D/', '', (string) BanglaInput::digits($words));
        $jobs = GarageJob::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->where(fn ($q) => $q->whereIn('vehicle_id', $vehicles)->when($number !== '' && strlen($number) <= 6, fn ($w) => $w->orWhere('serial', (int) $number)))->select('id');

        return $query->whereIn($query->getModel() instanceof GarageBill ? 'garage_bills.job_id' : 'garage_jobs.id', $jobs);
    }
}
