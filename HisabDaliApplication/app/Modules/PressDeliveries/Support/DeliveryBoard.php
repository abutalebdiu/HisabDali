<?php

namespace App\Modules\PressDeliveries\Support;

use App\Models\Business;
use App\Modules\PressDeliveries\Models\PressDelivery;
use App\Modules\PressJobs\Models\PressJob;
use App\Modules\PressJobs\Support\JobBoard;
use App\Modules\PressJobs\Support\Jobs;
use App\Modules\PressRates\Support\PressSettings;
use App\Support\BanglaInput;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/** M46.03 What has to go out: late, today, ready and waiting for its day; and what went out in the last days. Reads only. Added by hand (batch 29). */
final class DeliveryBoard
{
    /** @return array{parts: array<string, Collection<int, PressJob>>, given: array<string, array<string, mixed>>, out: Collection<int, PressDelivery>, days: int} */
    public static function of(Business $business): array
    {
        [$today, $days] = [PressSettings::today(), (int) PressSettings::get('delivery_days')];
        $jobs = Jobs::query($business)->where(fn ($q) => $q->where('state', PressJob::READY)->orWhere(fn ($w) => $w->whereIn('state', PressJob::TO_DO)->where('due_on', '<=', $today)))
            ->orderBy('due_on')->orderByDesc('urgent')->orderByRaw('due_time nulls last')->orderBy('serial')->limit(JobBoard::MOST)->get();
        $parts = $jobs->groupBy(fn (PressJob $j) => match (true) {
            $j->due_on->toDateString() < $today => 'late', $j->due_on->toDateString() === $today => 'today', default => 'waiting'
        });

        return ['parts' => collect(['late', 'today', 'waiting'])->mapWithKeys(fn ($k) => [$k => $parts->get($k, collect())])->all(), 'given' => Deliveries::many($jobs), 'days' => $days,
            'out' => Deliveries::query($business)->with('job')->whereNull('cancelled_at')->where('given_on', '>', CarbonImmutable::parse($today)->subDays($days)->toDateString())->orderByDesc('given_on')->orderByDesc('serial')->limit(JobBoard::MOST)->get()];
    }

    /** Jobs as on their own page; deliveries by number, who took it or the number of the courier. */
    public static function search(Business $business, string $words): array
    {
        $jobs = Jobs::search($business, $words)->where('state', '<>', PressJob::CANCELLED)->orderByDesc('serial')->limit(50)->get();
        $plain = trim((string) BanglaInput::digits($words));
        $like = '%'.addcslashes(mb_strtolower($plain), '\\%_').'%';
        $out = Deliveries::query($business)->with('job')->where(fn ($q) => $q->whereRaw('lower(taken_by) like ?', [$like])->orWhereRaw('lower(courier_no) like ?', [$like])->when(preg_match('/^\d{1,9}$/', $plain) === 1, fn ($w) => $w->orWhere('serial', (int) $plain)))
            ->orderByDesc('serial')->limit(50)->get();

        return ['parts' => ['found' => $jobs], 'given' => Deliveries::many($jobs), 'days' => 0, 'out' => $out];
    }
}
