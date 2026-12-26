<?php

namespace App\Modules\SackAdvances\Support;

use App\Models\Business;
use App\Models\User;
use App\Modules\CoreReports\Support\Fmt;
use App\Modules\Reports\Support\ReportExport;
use App\Modules\Reports\Support\ReportPeriod;
use App\Modules\Reports\Support\ReportRegistry;
use App\Modules\SackAdvances\Models\SackAdvance;
use App\Support\Display;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Symfony\Component\HttpFoundation\Response;

/** M61.04 The advances of a storage: the list, sums by lender, and the same on paper, in Excel and as CSV. Added by hand (batch 37). */
final class AdvanceReport
{
    public const KEY = 'agri.rice_mill.sack_advances';

    public const STATES = ['open', 'late', 'done', 'undone'];

    /** $f: state, lender, party. @param array{state: string, lender: string, party: string} $f @return Builder<SackAdvance> */
    public static function query(Business $b, array $f): Builder
    {
        $today = AdvanceSettings::today();

        return SackAdvance::query()->withoutGlobalScope('business')->where('business_id', $b->getKey())->with(['lender', 'farmer', 'lots', 'steps'])
            ->when($f['state'] !== 'undone', fn ($q) => $q->whereNull('undone_at'), fn ($q) => $q->whereNotNull('undone_at'))
            ->when($f['state'] === 'open', fn ($q) => $q->whereNull('closed_on'))->when($f['state'] === 'late', fn ($q) => $q->whereNull('closed_on')->where('due_on', '<', $today))->when($f['state'] === 'done', fn ($q) => $q->whereNotNull('closed_on'))
            ->when($f['lender'] !== '', fn ($q) => $q->where('lender_party_id', $f['lender']))->when($f['party'] !== '', fn ($q) => $q->where('party_id', $f['party']))
            ->orderByRaw('closed_on is not null')->orderBy('due_on')->orderByDesc('number');
    }

    /** For each lender: advances that stand, given, paid back, sacks held, and his money that lies with the storage (from the ledger). @return array<string, array{name: string, n: int, given: int, back: int, sacks: int, here: int}> */
    public static function byLender(Business $b): array
    {
        $here = LenderMoney::all($b);
        $out = [];

        foreach (SackAdvance::query()->withoutGlobalScope('business')->where('business_id', $b->getKey())->whereNull('undone_at')->with(['lender', 'lots', 'steps'])->get()->groupBy('lender_party_id') as $id => $of) {
            $f = $of->map(fn (SackAdvance $a) => SackAdvances::figures($a));
            $out[$id] = ['name' => (string) $of[0]->lender->name, 'n' => $of->count(), 'given' => (int) $f->sum('given'), 'back' => (int) $f->sum('back'), 'sacks' => (int) $of->sum(fn (SackAdvance $a) => self::held($a)), 'here' => $here[$id] ?? 0];
        }

        uasort($out, fn ($a, $z) => strcmp($a['name'], $z['name']));

        return $out;
    }

    /** Sacks still held for one advance, out of its loaded lots and steps. */
    public static function held(SackAdvance $a): int
    {
        return ! $a->stands() ? 0 : max(0, (int) $a->lots->sum('sacks') - (int) $a->steps->filter(fn ($s) => $s->kind === 'freed' && $s->stands())->sum('sacks'));
    }

    /** @param Collection<int, SackAdvance> $rows @param array<string, string> $filters */
    public static function respond(Business $b, User $user, Collection $rows, array $filters, string $format): Response
    {
        $today = AdvanceSettings::today();
        $f = $rows->map(fn (SackAdvance $a) => SackAdvances::figures($a));
        $keys = ['no', 'farmer', 'lender', 'given_on', 'due_on', 'sum', 'back', 'said', 'sacks', 'state'];

        return ReportExport::respond($b, $user, ReportRegistry::find(self::KEY), ReportPeriod::make('custom', $today, $today), array_map(fn (string $k) => ['key' => $k, 'label' => __('sack_advances.columns.'.$k), 'money' => in_array($k, ['sum', 'back', 'said'], true), 'align' => in_array($k, ['sum', 'back', 'said'], true) ? 'right' : 'left'], $keys),
            $rows->values()->map(fn (SackAdvance $a, int $i) => ['no' => Display::number($a->number), 'farmer' => $a->farmer->name, 'lender' => $a->lender->name, 'given_on' => Fmt::date($a->given_on->toDateString()), 'due_on' => Fmt::date($a->due_on->toDateString()), 'sum' => Fmt::money($a->paisa), 'back' => Fmt::money($f[$i]['back']),
                'said' => $f[$i]['said'] === null ? '' : Fmt::money($f[$i]['said']), 'sacks' => Display::number(self::held($a)), 'state' => __('sack_advances.state.'.$a->state($today))])->all(),
            ['no' => __('sack_advances.total'), 'sum' => Fmt::money((int) $rows->sum('paisa')), 'back' => Fmt::money((int) $f->sum('back')), 'sacks' => Display::number((int) $rows->sum(fn (SackAdvance $a) => self::held($a)))], $format, true, $filters);
    }
}
