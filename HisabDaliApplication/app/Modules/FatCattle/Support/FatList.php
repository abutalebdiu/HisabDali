<?php

namespace App\Modules\FatCattle\Support;

use App\Models\Business;
use App\Models\User;
use App\Modules\BuyerAdvances\Support\Advances;
use App\Modules\DairyCows\Support\CowList;
use App\Modules\FatCattle\Models\FatBuy;
use App\Modules\FatCattle\Models\FatLot;
use App\Modules\FatWeights\Support\Weights;
use App\Modules\Ledger\Support\Money;
use App\Modules\Livestock\Models\LivestockUnit;
use App\Modules\Livestock\Support\LivestockSettings;
use App\Modules\Livestock\Support\Records;
use App\Modules\Livestock\Support\UnitFigures;
use App\Modules\PrintTemplates\Support\PrintLayout;
use App\Modules\Reports\Support\ReportExport;
use App\Modules\Reports\Support\ReportPeriod;
use App\Support\Access\Access;
use App\Support\Audit\Audit;
use App\Support\BanglaInput;
use App\Support\Display;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Symfony\Component\HttpFoundation\Response;

/** M59.01 What the lists of animals and of purchases show, for the page, the paper and Excel. A few queries for the whole farm. Reads only. Added by hand (batch 36). */
final class FatList
{
    /** Animals in no lot, as a filter of the list. */
    public const NO_LOT = 'none';

    /** Prices are for who writes or sees the money. */
    public static function money(): bool
    {
        return Access::allowsAny(['agri.livestock.money.create', 'agri.livestock.profit.view']);
    }

    /**
     * @return array{animals: Collection<int, LivestockUnit>, counts: array<string, int>, all: int} counts by lot id, '' for none
     */
    public static function find(Business $b, bool $gone, ?string $lot, string $search): array
    {
        $all = FatCattle::all($b, $gone);
        $counts = $all->countBy(fn (LivestockUnit $u) => (string) $u->fat?->fat_lot_id)->all();
        $plain = fn (?string $v) => mb_strtolower((string) BanglaInput::digits((string) $v));
        $needle = $plain(trim($search));

        return ['animals' => $all->filter(fn (LivestockUnit $u) => ($lot === null || (string) $u->fat?->fat_lot_id === ($lot === self::NO_LOT ? '' : $lot)) && ($needle === '' || str_contains($plain($u->asset->name), $needle) || str_contains($plain($u->tag), $needle) || str_contains($plain($u->asset->code), $needle)))->values(), 'counts' => $counts, 'all' => $all->count()];
    }

    /** By unit id, for the cards. @param Collection<int, LivestockUnit> $animals @return array<string, array<string, mixed>> */
    public static function more(Business $b, Collection $animals, bool $gone = false): array
    {
        $ids = $animals->map(fn (LivestockUnit $u) => (string) $u->getKey())->all();
        $series = Weights::series($b, $ids);

        return [
            'weights' => array_map(Weights::figures(...), $series), 'estimates' => array_map(Weights::estimates(...), $series), 'steps' => array_filter(array_map(Weights::step(...), $series)), 'waiting' => $gone ? [] : Records::waitingMany($ids, LivestockSettings::today()),
            'trades' => self::money() ? FatBuys::trades($ids) : [], 'booked' => $gone ? [] : self::booked($b, $ids), 'left' => $gone ? CowList::left($ids) : [],
        ];
    }

    /** Days on the farm up to today, or to the day it left; the first day counts. */
    public static function days(LivestockUnit $u): int
    {
        $to = $u->asset->isActive() || $u->asset->status_on === null ? LivestockSettings::today() : $u->asset->status_on->toDateString();

        return max(0, Weights::days($u->got_on->toDateString(), $to)) + 1;
    }

    /** Days to the day he means to sell the lot; below zero when it is over, null without a day. */
    public static function left(?FatLot $lot): ?int
    {
        return $lot?->sell_on === null ? null : (int) CarbonImmutable::parse(LivestockSettings::today())->diffInDays(CarbonImmutable::parse($lot->sell_on->toDateString()));
    }

    /** Animals a buyer has paid an advance for (M59.04). @param list<string> $ids @return array<string, bool> by unit id */
    private static function booked(Business $b, array $ids): array
    {
        return $ids === [] ? [] : array_map(fn () => true, array_intersect_key(Advances::onUnits($b)->all(), array_flip($ids)));
    }

    /** The animals on paper or as Excel. */
    public static function file(Business $b, User $user, ?string $lot, bool $excel): Response
    {
        $animals = self::find($b, false, $lot, '')['animals'];
        $more = self::more($b, $animals);
        $lots = FatCattle::lots($b);
        $money = self::money();
        $n = fn (?float $v) => $v === null ? '' : self::plain($v);
        $word = fn (string $k) => (string) __('fat_cattle.fields.'.$k);
        $columns = [['key' => 'name', 'label' => $word('name')], ['key' => 'tag', 'label' => $word('tag')], ['key' => 'lot', 'label' => $word('lot_id')], ['key' => 'sort', 'label' => $word('sort')], ['key' => 'age', 'label' => (string) __('fat_cattle.show.age')], ['key' => 'got_on', 'label' => (string) __('fat_cattle.show.got_on')], ['key' => 'days', 'label' => (string) __('fat_cattle.show.days'), 'align' => 'right'],
            ['key' => 'first', 'label' => (string) __('fat_weights.first'), 'align' => 'right'], ['key' => 'last', 'label' => (string) __('fat_weights.last'), 'align' => 'right'], ['key' => 'per_day', 'label' => (string) __('fat_weights.per_day'), 'align' => 'right'], ...($money ? [['key' => 'price', 'label' => $word('price'), 'align' => 'right']] : [])];
        $rows = $animals->map(function (LivestockUnit $u) use ($more, $lots, $n, $money, $excel) {
            $id = (string) $u->getKey();
            $w = $more['weights'][$id];
            $trade = $more['trades'][$id] ?? null;

            return ['name' => $u->asset->name, 'tag' => (string) $u->tag, 'lot' => (string) ($lots[$u->fat?->fat_lot_id] ?? ''), 'sort' => $u->kindName().' '.FatCattle::sortName($u), 'age' => (string) UnitFigures::ageOf($u), 'got_on' => Display::date($u->got_on), 'days' => (string) self::days($u), 'first' => $n($w['first']), 'last' => $n($w['last']), 'per_day' => $n($w['per_day'])]
                + ($money ? ['price' => $trade === null ? '' : ($excel ? self::taka($trade->total_paisa) : Money::show($trade->total_paisa))] : []);
        })->all();

        return self::table($b, $user, (string) __('fat_cattle.paper.list').(isset($lots[$lot]) ? ': '.$lots[$lot] : ''), 'panel.fat_cattle.index', $columns, $rows, null, null, $excel, 'fat_cattle', (string) __('fat_weights.estimate_note'));
    }

    /** The purchases of some days on paper or as Excel. @param Collection<int, FatBuy> $buys with party @param array<string, array<string, int>> $sums */
    public static function buys(Business $b, User $user, ?ReportPeriod $period, Collection $buys, array $sums, bool $excel): Response
    {
        $m = fn (int $p) => $excel ? self::taka($p) : Money::show($p);
        $columns = [['key' => 'day', 'label' => (string) __('fat_buys.fields.done_on')], ['key' => 'place', 'label' => (string) __('fat_buys.fields.place')], ['key' => 'seller', 'label' => (string) __('fat_buys.fields.party_id')], ['key' => 'n', 'label' => (string) __('fat_buys.count'), 'align' => 'right'],
            ...array_map(fn (string $k) => ['key' => $k, 'label' => (string) __('fat_buys.sums.'.$k), 'align' => 'right'], ['price', 'toll', 'broker', 'transport', 'total', 'due'])];
        $stand = $buys->whereNull('undone_at');
        $rows = $stand->map(fn (FatBuy $x) => ['day' => Display::date($x->done_on), 'place' => self::place($x), 'seller' => (string) $x->party?->name, 'n' => (string) $sums[$x->getKey()]['n']] + array_map($m, array_diff_key($sums[$x->getKey()], ['n' => 1])))->values()->all();
        $all = self::add($stand, $sums);

        return self::table($b, $user, (string) __('fat_buys.title'), 'panel.fat_buys.index', $columns, $rows, ['day' => (string) __('fat_buys.all'), 'place' => '', 'seller' => '', 'n' => (string) $all['n']] + array_map($m, array_diff_key($all, ['n' => 1])), $period, $excel, 'fat_buys');
    }

    /** "হাট: গাবতলী". */
    public static function place(FatBuy $x): string
    {
        return implode(': ', array_filter([(string) __('fat_cattle.places.'.$x->place), $x->place_name]));
    }

    /** @param Collection<int, FatBuy> $buys @param array<string, array<string, int>> $sums @return array<string, int> */
    public static function add(Collection $buys, array $sums): array
    {
        $all = ['n' => 0, 'price' => 0, 'toll' => 0, 'broker' => 0, 'transport' => 0, 'total' => 0, 'due' => 0];

        foreach ($buys as $x) {
            foreach ($all as $k => $v) {
                $all[$k] = $v + $sums[(string) $x->getKey()][$k];
            }
        }

        return $all;
    }

    /**
     * A table on A4 or as Excel, for the pages of a fattening farm.
     *
     * @param  list<array<string, mixed>>  $columns
     * @param  list<array<string, string>>  $rows
     * @param  array<string, string>|null  $totals
     */
    public static function table(Business $b, User $user, string $title, string $back, array $columns, array $rows, ?array $totals, ?ReportPeriod $period, bool $excel, string $file, ?string $note = null): Response
    {
        Audit::record('agri.livestock.unit.exported', $b, summary: (string) __('fat_cattle.audit.exported', ['title' => $title, 'format' => $excel ? 'XLSX' : 'PDF'], 'bn'), meta: ['rows' => count($rows)], business: $b);

        if (! $excel) {
            return response()->view('fat_cattle::print.table', ['layout' => self::layout($b), 'title' => $title, 'docNumber' => '', 'docDate' => $period?->label() ?? Display::date(CarbonImmutable::now('Asia/Dhaka')), 'back' => $back, 'columns' => $columns, 'rows' => $rows, 'totals' => $totals, 'note' => $note, 'wide' => count($columns) > 8]);
        }

        $today = LivestockSettings::today();

        return ReportExport::excel(['business' => $b, 'user' => $user, 'title' => $title, 'period' => $period ?? ReportPeriod::make('custom', $today, $today), 'filters' => $note === null ? [] : [(string) __('fat_weights.title') => $note], 'money' => true, 'columns' => $columns, 'rows' => $rows, 'totals' => $totals], $file.'_'.$today.'.xlsx');
    }

    /** @return array<string, mixed> */
    public static function layout(Business $b): array
    {
        return ['show_signature' => false, 'language' => app()->getLocale()] + PrintLayout::for($b, 'invoice', paper: 'a4');
    }

    /** 12.5 for a cell of Excel. */
    public static function plain(float $v): string
    {
        return rtrim(rtrim(number_format($v, 2, '.', ''), '0'), '.');
    }

    /** 1250.50 for a cell of Excel. */
    public static function taka(int $paisa): string
    {
        return number_format($paisa / 100, 2, '.', '');
    }
}
