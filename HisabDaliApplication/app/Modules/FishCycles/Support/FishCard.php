<?php

namespace App\Modules\FishCycles\Support;

use App\Models\Business;
use App\Models\User;
use App\Modules\FishArots\Support\Arots;
use App\Modules\FishPonds\Models\FishLease;
use App\Modules\FishPonds\Support\Leases;
use App\Modules\FishPonds\Support\Ponds;
use App\Modules\Ledger\Support\Money;
use App\Modules\Livestock\Models\LivestockBatch;
use App\Modules\Reports\Support\CardProvider;
use App\Modules\Reports\Support\ReportAccess;
use App\Modules\Reports\Support\ReportPeriod;
use App\Support\Display;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/** M85 First page of a fish farm: ponds with fish, feed of today, deaths of seven days, what arotdars owe, the next money of a lease. Added by hand (batch 47). */
final class FishCard implements CardProvider
{
    public function card(Business $b, User $u, ReportPeriod $p, bool $money): array
    {
        $row = fn (string $k, string $v, array $with = []) => ['label' => __('fish_cycles.card.'.$k, $with), 'amount' => $v];
        $today = CycleSettings::today();
        $ponds = Ponds::all($b)->count();
        $ids = Cycles::running($b)->map(fn (LivestockBatch $c) => (string) $c->getKey())->all();
        $sum = fn (string $kind, string $sql) => $ids === [] ? 0.0 : (float) DB::table('livestock_records')->whereIn('livestock_batch_id', $ids)->whereNull('cancelled_at')->where('kind', $kind)->when($kind === 'feed', fn ($q) => $q->where('done_on', $today), fn ($q) => $q->whereBetween('done_on', [CarbonImmutable::parse($today)->subDays(6)->toDateString(), $today]))->selectRaw($sql.' as n')->value('n');
        $rows = [
            $row('ponds', (string) __('fish_cycles.card.ponds_of', ['n' => Display::quantity(count($ids)), 'of' => Display::quantity($ponds)])),
            $row('feed', (string) __('fish_cycles.now.kg', ['n' => Display::quantity(round($sum('feed', "coalesce(sum(coalesce((details->>'kg')::numeric, case when unit = 'kg' then qty end)), 0)"), 1))])),
            $row('deaths', Display::quantity((int) $sum('death', 'coalesce(-sum(heads), 0)'))),
        ];

        if (ReportAccess::holds($b, $u, 'agri.fishery.arot.view') && ($owed = self::owed($b)) !== null) {
            $rows[] = $row('arots', Money::show($owed));
        }
        if (ReportAccess::holds($b, $u, 'agri.fishery.lease.view') && ($next = self::lease($b)) !== null) {
            $rows[] = $row('lease', Money::show($next['left']), ['day' => Display::date(CarbonImmutable::parse($next['on']))]);
        }

        return ['empty' => $ponds === 0, 'rows' => $rows];
    }

    /** What the arotdars of the farm (M85.04) owe for fish, as their own page has it, or null without any. */
    private static function owed(Business $b): ?int
    {
        return DB::table('fish_arots')->where('business_id', $b->getKey())->exists() ? Arots::owed($b) : null;
    }

    /** The oldest money of a running lease that is late or comes within its days of reminder. @return array{on: string, left: int}|null */
    private static function lease(Business $b): ?array
    {
        $until = fn (FishLease $l) => CarbonImmutable::parse(CycleSettings::today())->addDays(max(30, (int) $l->remind_days))->toDateString();

        return Leases::all($b, false)->flatMap(fn (FishLease $l) => array_filter(Leases::dues($l, $until($l)), fn (array $d) => $d['left'] > 0))->sortBy('on')->first();
    }
}
