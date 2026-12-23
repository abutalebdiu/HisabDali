<?php

namespace App\Modules\PressDeliveries\Support;

use App\Models\Business;
use App\Modules\PressDeliveries\Models\PressDelivery;
use App\Modules\PressJobs\Models\PressJob;
use App\Modules\PressJobs\Support\JobMoney;
use App\Modules\PressJobs\Support\Jobs;
use App\Modules\PressRates\Support\PressException;
use App\Modules\PressRates\Support\PressSettings;
use App\Support\Audit\Audit;
use App\Support\Display;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * M46.03 The only writer of press_deliveries. A job goes out whole or in
 * parts; when all of it is out (or the person says that nothing more comes)
 * the job is delivered, and ready again when a delivery is taken back. The
 * challans of M12.09 are not used: they need a sale or an order with lines of
 * items, and a job may have neither. Locks: the job, then the running number
 * of the business. Added by hand (batch 29).
 */
final class Deliveries
{
    /**
     * @param  array<string, mixed>  $data  form_key, given_on, pieces, packets, way, taken_by, courier_no, place, note, last; over_yes, due_yes
     * @param  bool  $money  the person may see money, so what is owed is asked about
     *
     * @throws PressException state, over_ask, due_ask, day_future, day_old, pieces
     */
    public static function make(Business $business, PressJob $job, array $data, string $userId, bool $money): PressDelivery
    {
        return DB::transaction(function () use ($business, $job, $data, $userId, $money) {
            $row = Jobs::lock($job);
            $all = PressDelivery::query()->withoutGlobalScope('business')->where('business_id', $business->getKey());

            if (($before = (clone $all)->where('form_key', $data['form_key'])->first()) !== null) {
                return $before;
            }

            $row->isOpen() || throw new PressException('state', ['state' => $row->stateLabel()]);
            $pieces = (int) ($data['pieces'] ?? 0);
            $pieces > 0 || throw new PressException('pieces', [], 'pieces');
            [$day, $today, $back] = [(string) $data['given_on'], PressSettings::today(), (int) PressSettings::get('delivery_back_days')];
            $day > $today && throw new PressException('day_future', [], 'given_on');
            $day < CarbonImmutable::parse($today)->subDays($back)->toDateString() && throw new PressException('day_old', ['n' => Display::number($back)], 'given_on');
            $left = self::figures($row)['left'];
            $pieces > $left && empty($data['over_yes']) && throw new PressException('over_ask', ['left' => Display::number($left)], 'over_yes');
            $money && empty($data['due_yes']) && PressSettings::of($business)['ask_due'] && self::owed($row) > 0 && throw new PressException('due_ask', [], 'due_yes');

            DB::select('select pg_advisory_xact_lock(hashtext(?))', ['press.delivery:'.$business->getKey()]);
            $delivery = (new PressDelivery)->forceFill(['business_id' => $business->getKey(), 'job_id' => $row->getKey(), 'serial' => 1 + (int) (clone $all)->max('serial'), 'pieces' => $pieces, 'created_by' => $userId, 'last' => ! empty($data['last'])]
                + array_intersect_key($data, array_flip(['form_key', 'given_on', 'packets', 'way', 'taken_by', 'courier_no', 'place', 'note'])));
            $delivery->save();
            self::figures($row)['all'] && Jobs::handedOver($row, $day);
            Audit::record('service.press.delivery.created', $row->operation, summary: __('press_deliveries.audit.created', ['code' => $row->code(), 'n' => $delivery->label(), 'pieces' => Display::number($pieces)], 'bn'), business: $business);

            return $delivery;
        });
    }

    /** It came back, or was written wrongly. With pieces still to go out the job is ready again. @throws PressException reason */
    public static function takeBack(Business $business, PressDelivery $given, ?string $reason, string $userId): PressDelivery
    {
        return DB::transaction(function () use ($business, $given, $reason, $userId) {
            $row = Jobs::lock((new PressJob)->forceFill(['id' => $given->job_id]));
            $delivery = PressDelivery::query()->withoutGlobalScope('business')->whereKey($given->getKey())->lockForUpdate()->firstOrFail();

            if ($delivery->cancelled_at !== null) {
                return $delivery;
            }

            $reason = trim((string) $reason) === '' ? throw new PressException('reason', [], 'reason') : mb_substr(trim((string) $reason), 0, 200);
            $delivery->forceFill(['cancelled_at' => now(), 'cancel_reason' => $reason, 'cancelled_by' => $userId])->save();

            if ($row->state === PressJob::DELIVERED && self::figures($row)['given'] < $row->quantity) {
                // "Nothing more comes" was said of another delivery while these pieces were still out.
                PressDelivery::query()->withoutGlobalScope('business')->where('job_id', $row->getKey())->whereNull('cancelled_at')->where('last', true)->update(['last' => false]);
                Jobs::move($row, PressJob::READY);
            }

            Audit::record('service.press.delivery.cancelled', $row->operation, summary: __('press_deliveries.audit.cancelled', ['code' => $row->code(), 'n' => $delivery->label()], 'bn'), meta: ['reason' => $reason], business: $business);

            return $delivery;
        });
    }

    /** @return array{given: int, left: int, all: bool, count: int} of the deliveries that stand */
    public static function figures(PressJob $job): array
    {
        return self::many([$job])[(string) $job->getKey()];
    }

    /** @param iterable<PressJob> $jobs @return array<string, array{given: int, left: int, all: bool, count: int}> by the key of the job, one query for all */
    public static function many(iterable $jobs): array
    {
        $jobs = collect($jobs);
        $rows = $jobs->isEmpty() ? collect() : PressDelivery::query()->withoutGlobalScope('business')->whereIn('job_id', $jobs->map(fn (PressJob $j) => $j->getKey())->all())->whereNull('cancelled_at')
            ->groupBy('job_id')->selectRaw('job_id, sum(pieces) as given, count(*) as n, bool_or(last) as closing')->toBase()->get()->keyBy('job_id');

        return $jobs->mapWithKeys(function (PressJob $job) use ($rows) {
            $row = $rows->get((string) $job->getKey());
            $given = (int) ($row->given ?? 0);

            return [(string) $job->getKey() => ['given' => $given, 'left' => max(0, $job->quantity - $given), 'all' => $row !== null && ($row->closing || $given >= $job->quantity), 'count' => (int) ($row->n ?? 0)]];
        })->all();
    }

    /**
     * What the customer still owes for the job, as far as it is written: of its quotation, or its price while there is
     * no bill and no advance at all. In paisa; null when no price is known.
     */
    public static function owed(PressJob $job): ?int
    {
        $q = $job->liveQuotation();

        if ($q === null) {
            return $job->price_paisa;
        }

        $money = JobMoney::of($q);

        return max(0, $money['due'] + $money['to_bill'] - $money['advance']);
    }

    /** @return Collection<int, PressDelivery> newest first */
    public static function of(PressJob $job): Collection
    {
        return PressDelivery::query()->withoutGlobalScope('business')->where('job_id', $job->getKey())->with('creator:id,name')->orderByDesc('serial')->get();
    }

    /** @return Builder<PressDelivery> */
    public static function query(Business $business): Builder
    {
        return PressDelivery::query()->withoutGlobalScope('business')->where('press_deliveries.business_id', $business->getKey());
    }
}
