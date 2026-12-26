<?php

namespace App\Modules\DairyCows\Support;

use App\Models\Business;
use App\Models\User;
use App\Modules\CarePlans\Support\CareTasks;
use App\Modules\DairyBreeding\Support\Breeding;
use App\Modules\DairyMilk\Support\MilkFigures;
use App\Modules\Livestock\Models\LivestockRecord;
use App\Modules\Livestock\Models\LivestockUnit;
use App\Modules\Livestock\Support\Care;
use App\Modules\Livestock\Support\LivestockSettings;
use App\Modules\Livestock\Support\Records;
use App\Modules\Livestock\Support\UnitFigures;
use App\Modules\PrintTemplates\Support\PrintLayout;
use App\Modules\Reports\Support\ReportExport;
use App\Modules\Reports\Support\ReportPeriod;
use App\Support\Audit\Audit;
use App\Support\BanglaInput;
use App\Support\Display;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Symfony\Component\HttpFoundation\Response;

/** M58.01 What the list of cows shows beside the animals: milk, waiting days, what comes next; for the page, the paper and Excel. A few queries for the whole farm. Reads only. Added by hand (batch 35). */
final class CowList
{
    /**
     * @return array{cows: Collection<int, LivestockUnit>, counts: array<string, int>, all: int}
     */
    public static function find(Business $b, bool $gone, ?string $group, string $search): array
    {
        $all = Cows::all($b, $gone);
        $counts = array_fill_keys(Cows::GROUPS, 0);
        $all->each(function (LivestockUnit $u) use (&$counts) {
            $counts[Cows::group($u)]++;
        });
        $plain = fn (?string $v) => mb_strtolower((string) BanglaInput::digits((string) $v));
        $needle = $plain(trim($search));
        $hit = fn (LivestockUnit $u) => $needle === '' || str_contains($plain($u->asset->name), $needle) || str_contains($plain($u->tag), $needle) || str_contains($plain($u->asset->code), $needle);
        $cows = $all->filter(fn (LivestockUnit $u) => ($group === null || Cows::group($u) === $group) && $hit($u));

        // In milk first, then dry, heifers, calves, bulls; by name within each.
        return ['cows' => $gone ? $cows->values() : $cows->sortBy(fn (LivestockUnit $u) => array_search(Cows::group($u), Cows::GROUPS, true))->values(), 'counts' => $counts, 'all' => $all->count()];
    }

    /**
     * By unit id, for the cards.
     *
     * @param  Collection<int, LivestockUnit>  $cows
     * @return array{milk: array<string, array{today: ?float, yesterday: ?float}>, waiting: array<string, array<string, mixed>>, breeding: array<string, array<string, mixed>>, next: Collection<string, mixed>, tasks: array<string, mixed>}
     */
    public static function more(Business $b, Collection $cows): array
    {
        $ids = $cows->map(fn (LivestockUnit $u) => (string) $u->getKey())->all();
        $today = LivestockSettings::today();
        $yesterday = CarbonImmutable::parse($today)->subDay()->toDateString();
        $days = MilkFigures::days($b, $ids, $yesterday, $today);
        $milk = [];

        foreach ($ids as $id) {
            $milk[$id] = ['today' => MilkFigures::sum($days[$id][$today] ?? null), 'yesterday' => MilkFigures::sum($days[$id][$yesterday] ?? null)];
        }

        return ['milk' => $milk, 'waiting' => Records::waitingMany($ids, $today), 'breeding' => array_intersect_key(Breeding::states($b), array_flip($ids)), 'next' => Care::next('livestock_unit_id', $ids)->groupBy('livestock_unit_id'), 'tasks' => CareTasks::nextMany('livestock_unit_id', $ids)];
    }

    /** What her breeding page says, in one line, or null. "due" of Breeding::state() is the calving only while she is pregnant. @param array<string, mixed>|null $b */
    public static function breeding(?array $b): ?string
    {
        $day = ($b['due'] ?? null) === null ? null : Display::date(CarbonImmutable::parse($b['due']));

        return match ($b['state'] ?? 'none') {
            'pregnant', 'dry' => implode(' · ', array_filter([__('dairy_cows.card.pregnant'), $day === null ? null : __('dairy_cows.card.due', ['day' => $day])])),
            'served' => (string) __($day === null ? 'dairy_cows.card.served' : 'dairy_cows.card.check', ['day' => $day]),
            'open' => $day === null ? null : (string) __('dairy_cows.card.heat', ['day' => $day]),
            default => null,
        };
    }

    /** How those that are gone left: sold, died, given, eaten; in the language of the page. @param list<string> $ids @return array<string, string> by unit id */
    public static function left(array $ids): array
    {
        $hows = [LivestockRecord::DEATH => 'died', 'sold' => 'sold', 'given' => 'given', 'home' => 'eaten'];

        return LivestockRecord::query()->withoutGlobalScope('business')->standing()->whereIn('livestock_unit_id', $ids)->whereIn('kind', [LivestockRecord::OUT, LivestockRecord::DEATH])->orderBy('created_at')->get(['id', 'livestock_unit_id', 'kind', 'why'])
            ->mapWithKeys(fn (LivestockRecord $r) => [$r->livestock_unit_id => ($how = $hows[$r->kind === LivestockRecord::DEATH ? $r->kind : $r->why] ?? null) === null ? null : (string) __('dairy_cows.leave.hows.'.$how)])->filter()->all();
    }

    /** The list on paper or as Excel. */
    public static function file(Business $b, User $user, ?string $group, bool $excel): Response
    {
        $cows = self::find($b, false, $group, '')['cows'];
        $more = self::more($b, $cows);
        $title = (string) __('dairy_cows.paper.list').($group !== null ? ': '.__('dairy_cows.groups.'.$group) : '');
        Audit::record('agri.livestock.unit.exported', $b, summary: (string) __('dairy_cows.audit.exported', ['format' => $excel ? 'XLSX' : 'PDF'], 'bn'), meta: ['rows' => $cows->count()], business: $b);
        $calvings = Cows::calvings($cows->map(fn (LivestockUnit $u) => (string) $u->getKey())->all());
        $rows = $cows->map(function (LivestockUnit $u) use ($more, $calvings) {
            $id = (string) $u->getKey();

            return ['name' => $u->asset->name, 'tag' => (string) $u->tag, 'group' => Cows::groupName($u), 'breed' => (string) $u->breed, 'age' => (string) UnitFigures::ageOf($u), 'calvings' => $calvings[$id] === 0 ? '' : (string) $calvings[$id], 'milk' => $more['milk'][$id]['yesterday'] === null ? '' : rtrim(rtrim(number_format($more['milk'][$id]['yesterday'], 2, '.', ''), '0'), '.'),
                'due' => (string) self::breeding($more['breeding'][$id] ?? null)];
        })->all();
        $columns = [['key' => 'name', 'label' => (string) __('dairy_cows.fields.name')], ['key' => 'tag', 'label' => (string) __('dairy_cows.fields.tag')], ['key' => 'group', 'label' => (string) __('dairy_cows.paper.group')], ['key' => 'breed', 'label' => (string) __('dairy_cows.fields.breed')], ['key' => 'age', 'label' => (string) __('dairy_cows.show.age')],
            ['key' => 'calvings', 'label' => (string) __('dairy_cows.show.calvings'), 'align' => 'right'], ['key' => 'milk', 'label' => (string) __('dairy_cows.paper.litre_yesterday'), 'align' => 'right'], ['key' => 'due', 'label' => (string) __('dairy_cows.nav.breeding')]];

        if (! $excel) {
            return response()->view('dairy_cows::print.list', ['layout' => self::layout($b), 'title' => $title, 'docNumber' => '', 'docDate' => Display::date(CarbonImmutable::now('Asia/Dhaka')), 'columns' => $columns, 'rows' => $rows]);
        }

        $today = LivestockSettings::today();

        return ReportExport::excel(['business' => $b, 'user' => $user, 'title' => $title, 'period' => ReportPeriod::make('custom', $today, $today), 'filters' => [], 'money' => true, 'columns' => $columns, 'rows' => $rows, 'totals' => null], 'cows_'.$today.'.xlsx');
    }

    /** @return array<string, mixed> */
    public static function layout(Business $b): array
    {
        return ['show_signature' => false, 'language' => app()->getLocale()] + PrintLayout::for($b, 'invoice', paper: 'a4');
    }
}
