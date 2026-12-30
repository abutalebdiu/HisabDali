<?php

namespace App\Modules\ProfitLoss\Controllers;

use App\Http\Controllers\Controller;
use App\Models\Asset;
use App\Models\Business;
use App\Models\Membership;
use App\Models\Operation;
use App\Modules\AirTickets\Support\TicketVeil;
use App\Modules\Home\Support\Home;
use App\Modules\ProfitLoss\Support\ProfitPeriod;
use App\Modules\ProfitLoss\Support\ProfitService;
use App\Modules\ProfitLoss\Support\ProfitSettings;
use App\Modules\Stock\Support\Num;
use App\Support\Access\Access;
use App\Modules\Reports\Support\ModuleSwitch;
use App\Support\Access\CurrentBusiness;
use App\Support\Audit\Audit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * M13.06 Profit and loss (PG-A55 / PG-W19 "লাভ-ক্ষতি"), M33.02 one asset's
 * income, expense and profit, and the combined view of the person's
 * businesses (PG-A14 "সব ব্যবসা মিলিয়ে"). Added by hand; read only. Every
 * page reads in one snapshot (FR-M13.06-16).
 */
class ProfitLossController extends Controller
{
    public function index(Request $request): View
    {
        $business = CurrentBusiness::get();
        $bid = (string) $business->getKey();
        $groupBy = in_array($request->query('group_by'), (array) ProfitSettings::get('group_by'), true) ? (string) $request->query('group_by') : 'none';
        $view = $request->query('view') === 'simple' ? 'simple' : 'accounts';
        $cycle = $request->query('operation_id')
            ? Operation::query()->where('operation_type', ProfitSettings::get('cycle_type'))->withTrashed()->find($request->query('operation_id'))
            : null;
        $filter = $cycle ? ['operation_id' => $cycle->getKey()] : [];
        $preset = $this->preset($request, $cycle ? 'life' : (string) ProfitSettings::get('default_preset'), $cycle ? ['life'] : []);
        $period = ProfitPeriod::resolve($preset, $request->query('from'), $request->query('to'), $cycle ? ProfitService::firstLine($bid, $filter) : null);

        $period = $this->loneTicket($bid, $period);
        $data = ['totals' => null, 'sections' => [], 'rows' => [], 'labels' => [], 'stock' => [], 'late' => 0];

        if ($period['error'] === null) {
            $data = ProfitService::snapshot(function () use ($bid, $period, $groupBy, $filter, $cycle) {
                $rows = $groupBy === 'none' ? [] : ProfitService::split($bid, $period['from'], $period['to'], $groupBy, $filter);
                $sections = ProfitService::sections($bid, $period['from'], $period['to'], $filter);
                $cycleIds = $cycle ? [(string) $cycle->getKey()] : ($groupBy === 'operation' ? array_values(array_filter(array_column($rows, 'key'))) : []);

                return [
                    'totals' => ProfitService::totals($bid, $period['from'], $period['to'], $filter),
                    'sections' => $sections,
                    'rows' => $rows,
                    'labels' => ProfitService::labels($groupBy, array_column($rows, 'key')),
                    'stock' => ProfitService::stockHeld($bid, $cycleIds),
                    'late' => ProfitService::lateEntries($bid, $period['from'], $period['to']),
                ];
            });
        }

        return view('profit_loss::profit_loss.index', [
            'business' => $business,
            'period' => $period,
            'presets' => array_merge((array) ProfitSettings::get('presets'), $cycle ? ['life'] : []),
            'groupBy' => $groupBy,
            'groups' => $this->groups(),
            'view' => $view,
            'cycle' => $cycle,
            'cycles' => Operation::query()->where('operation_type', ProfitSettings::get('cycle_type'))->orderByDesc('starts_on')->limit(200)->get(),
            'asOf' => now('Asia/Dhaka'),
            'topCosts' => ProfitService::topCosts($data['sections']),
            ...$data,
        ]);
    }

    /** M33.02 One asset: plot, machine or store (FR-M33.02-02..04, -07, -08). */
    public function asset(Request $request, Asset $asset): View
    {
        abort_unless(Access::allows(self::assetViewKey($asset)), 403);

        $bid = (string) $asset->business_id;
        $filter = ProfitService::assetFilter($asset);
        $preset = $this->preset($request, (string) ProfitSettings::get('default_preset'), ['all']);
        $period = ProfitPeriod::resolve($preset, $request->query('from'), $request->query('to'), ProfitService::firstLine($bid, $filter));
        $group = ProfitSettings::groupOf((string) $asset->asset_type);

        $data = ['totals' => null, 'sections' => [], 'rows' => [], 'labels' => [], 'stock' => [], 'wear' => ['depreciation' => 0, 'loss' => 0, 'gain' => 0, 'sale' => 0]];

        if ($period['error'] === null) {
            $data = ProfitService::snapshot(function () use ($bid, $period, $filter, $group) {
                $rows = $group === 'plot' ? ProfitService::split($bid, $period['from'], $period['to'], 'operation', $filter) : [];
                // Batch 25 (M33.05): depreciation and the gain or loss of a sale have lines of their own; everything else is the sum before them, as it was.
                $wear = ProfitService::wear($bid, $period['from'], $period['to'], $filter);
                $rows = array_values(array_filter(array_map(fn (array $r) => $r['key'] === null ? ProfitService::before($r, $wear) : $r, $rows), fn (array $r) => $r['key'] !== null || $r['income'] !== 0 || $r['expense'] !== 0));

                return [
                    'wear' => $wear,
                    'totals' => ProfitService::before(ProfitService::totals($bid, $period['from'], $period['to'], $filter), $wear),
                    'sections' => ProfitService::withoutWear(ProfitService::sections($bid, $period['from'], $period['to'], $filter)),
                    'rows' => $rows,
                    'labels' => ProfitService::labels('operation', array_column($rows, 'key')),
                    'stock' => ProfitService::stockHeld($bid, array_values(array_filter(array_column($rows, 'key')))),
                ];
            });
        }

        $area = $group === 'plot' ? $asset->areaDec() : null;

        return view('profit_loss::profit_loss.asset', [
            'asset' => $asset,
            'group' => $group,
            'period' => $period,
            'presets' => ['this_month', 'this_season', 'this_fy', 'all', 'custom'],
            'perDec' => $area && $data['totals'] ? (int) round($data['totals']['profit'] / $area) : null,
            'backUrl' => $this->assetUrl($asset),
            ...$data,
        ]);
    }

    /**
     * PG-A14 "সব ব্যবসা মিলিয়ে" (FR-M13.06-13, -14): every business where the
     * person is an active member; figures where they may see this report
     * there; the total adds only the businesses they own. A person's or a
     * family's own book is no business (batch 32): it stands apart, under its
     * own heading, and is never added into the profit.
     */
    public function combined(Request $request): View
    {
        $user = $request->user();
        $preset = $this->preset($request, (string) ProfitSettings::get('default_preset'), [], (array) ProfitSettings::get('combined_presets'));
        $period = ProfitPeriod::resolve($preset, $request->query('from'), $request->query('to'));

        $memberships = Membership::withoutGlobalScope('business')->with(['role'])
            ->where('user_id', $user->getKey())->where('status', Membership::ACTIVE)->get();
        $businesses = Business::query()->whereIn('id', $memberships->pluck('business_id'))->where('status', 'active')->orderBy('name')->get();

        $rows = [];
        $homes = [];
        $owned = [];
        $ownHomes = [];
        $total = ['income' => 0, 'expense' => 0, 'profit' => 0];
        $inter = ['difference' => 0, 'pairs' => []];

        if ($period['error'] === null) {
            ProfitService::snapshot(function () use ($memberships, $businesses, $user, $period, &$rows, &$homes, &$owned, &$ownHomes, &$total, &$inter) {
                foreach ($businesses as $business) {
                    $membership = $memberships->firstWhere('business_id', $business->getKey());
                    $isOwner = (string) $business->owner_id === (string) $user->getKey();
                    $canSee = $isOwner || in_array('core.ledger.profit.view', (array) ($membership?->role?->permissionKeys() ?? []), true);
                    $figures = $canSee ? ProfitService::totals((string) $business->getKey(), $period['from'], $period['to']) : null;

                    $row = ['business' => $business, 'role' => $membership?->role, 'owner' => $isOwner, 'figures' => $figures];

                    // Batch 33: a mess stands apart like a home; its costs belong to its members.
                    if (Home::is($business) || $business->type === \App\Modules\Mess\Support\Mess::TYPE) {
                        $homes[] = $row;
                        $isOwner && $ownHomes[] = (string) $business->getKey();

                        continue;
                    }

                    $rows[] = $row;

                    if ($isOwner && $figures) {
                        $owned[] = (string) $business->getKey();

                        foreach ($total as $k => $v) {
                            $total[$k] = $v + $figures[$k];
                        }
                    }
                }

                $inter = ProfitService::interBusiness([...$owned, ...$ownHomes], $period['to']);
            });
        }

        return view('profit_loss::profit_loss.combined', [
            'period' => $period,
            'presets' => (array) ProfitSettings::get('combined_presets'),
            'rows' => $rows,
            'homes' => $homes,
            // Money that went between a business and the own book is checked too.
            'checked' => count($owned) + count($ownHomes),
            'ownedCount' => count($owned),
            'total' => $total,
            'inter' => $inter,
            'currentId' => CurrentBusiness::id(),
        ]);
    }

    /** CSV of the page as filtered (FR-M13.06-12): totals, sections and the split rows. */
    public function export(Request $request): StreamedResponse
    {
        $business = CurrentBusiness::get();
        $bid = (string) $business->getKey();
        $groupBy = in_array($request->query('group_by'), (array) ProfitSettings::get('group_by'), true) ? (string) $request->query('group_by') : 'none';
        $cycle = $request->query('operation_id')
            ? Operation::query()->where('operation_type', ProfitSettings::get('cycle_type'))->withTrashed()->find($request->query('operation_id'))
            : null;
        $filter = $cycle ? ['operation_id' => $cycle->getKey()] : [];
        $preset = $this->preset($request, $cycle ? 'life' : (string) ProfitSettings::get('default_preset'), $cycle ? ['life'] : []);
        $period = ProfitPeriod::resolve($preset, $request->query('from'), $request->query('to'), $cycle ? ProfitService::firstLine($bid, $filter) : null);

        $period = $this->loneTicket($bid, $period);
        abort_if($period['error'] !== null, 422, __('profit_loss.msg.'.$period['error'], ['years' => ProfitSettings::get('max_years')]));

        [$totals, $sections, $rows, $labels] = ProfitService::snapshot(function () use ($bid, $period, $groupBy, $filter) {
            $rows = $groupBy === 'none' ? [] : ProfitService::split($bid, $period['from'], $period['to'], $groupBy, $filter);

            return [
                ProfitService::totals($bid, $period['from'], $period['to'], $filter),
                ProfitService::sections($bid, $period['from'], $period['to'], $filter),
                array_slice($rows, 0, (int) ProfitSettings::get('export_max_rows')),
                ProfitService::labels($groupBy, array_column($rows, 'key')),
            ];
        });

        $count = count($rows) + array_sum(array_map(fn ($s) => count($s['lines']), $sections));

        Audit::record('core.ledger.profit.exported', null, __('profit_loss.title'), [], [
            'period' => $period['preset'], 'from' => $period['from'], 'to' => $period['to'], 'group_by' => $groupBy,
            'operation_id' => $cycle?->getKey(), 'format' => 'csv', 'rows' => $count,
        ]);

        $user = $request->user();

        return response()->streamDownload(function () use ($business, $period, $groupBy, $totals, $sections, $rows, $labels, $user, $cycle) {
            $out = fopen('php://output', 'w');
            $m = fn (int $p) => Num::taka($p);
            fwrite($out, "\xEF\xBB\xBF");
            \App\Support\Csv::put($out, [__('profit_loss.title'), $business->name, $cycle ? $cycle->code.' '.$cycle->title : '']);
            \App\Support\Csv::put($out, [__('profit_loss.period'), $period['from'], $period['to'], __('profit_loss.as_of'), now('Asia/Dhaka')->format('Y-m-d H:i'), $user?->name]);
            \App\Support\Csv::put($out, []);
            \App\Support\Csv::put($out, [__('profit_loss.cards.income'), $m($totals['income'])]);
            \App\Support\Csv::put($out, [__('profit_loss.cards.expense'), $m($totals['expense'])]);
            \App\Support\Csv::put($out, [__('profit_loss.cards.profit'), $m($totals['profit'])]);

            foreach ($sections as $key => $section) {
                \App\Support\Csv::put($out, []);
                \App\Support\Csv::put($out, [__('profit_loss.sections.'.$key), '', $m($section['total'])]);

                foreach ($section['lines'] as $line) {
                    \App\Support\Csv::put($out, [$line['code'], $line['name'], $m($line['amount'])]);
                }
            }

            if ($rows !== []) {
                \App\Support\Csv::put($out, []);
                \App\Support\Csv::put($out, [__('profit_loss.groups.'.$groupBy), __('profit_loss.cards.income'), __('profit_loss.cards.expense'), __('profit_loss.cards.profit')]);

                foreach ($rows as $row) {
                    $label = $row['key'] === null ? __('profit_loss.no_key.'.$groupBy) : trim(($labels[$row['key']]['code'] ?? '').' '.($labels[$row['key']]['label'] ?? ''));
                    \App\Support\Csv::put($out, [$label, $m($row['income']), $m($row['expense']), $m($row['profit'])]);
                }
            }

            fclose($out);
        }, 'profit-loss-'.$period['from'].'-'.$period['to'].'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /** Batch 30 (M44.04): one air ticket alone in these days and a reader who may not see what it cost: the profit would tell it, so other days are to be chosen. */
    private function loneTicket(string $businessId, array $period): array
    {
        return $period['error'] === null && TicketVeil::lone($businessId, $period['from'], $period['to']) ? ['error' => 'one_ticket'] + $period : $period;
    }

    /** The preset asked for, else the default; $extra adds life/all; $only limits the list. */
    private function preset(Request $request, string $default, array $extra = [], ?array $only = null): string
    {
        $allowed = array_merge($only ?? (array) ProfitSettings::get('presets'), $extra);
        $asked = (string) $request->query('period', '');

        return in_array($asked, $allowed, true) ? $asked : $default;
    }

    /** Splits offered: crop cycle and plot only when the business has crop cycles or plots (module off → hidden). @return list<string> */
    private function groups(): array
    {
        $hasCycles = Operation::query()->where('operation_type', ProfitSettings::get('cycle_type'))->exists();
        $types = Asset::query()->distinct()->pluck('asset_type')->all();

        return array_values(array_filter((array) ProfitSettings::get('group_by'), fn (string $g) => match ($g) {
            'none' => true,
            'operation' => $hasCycles,
            'plot' => $hasCycles || array_intersect($types, ProfitSettings::assetTypes('plot')) !== [],
            default => array_intersect($types, ProfitSettings::assetTypes($g)) !== [],
        }));
    }

    /** The view key of the asset's type (FR-M33.02-11). */
    public static function assetViewKey(Asset $asset): string
    {
        return match ($asset->asset_type) {
            'land', 'pond' => 'agri.farm.plot.view',
            // Batch 49: the pages of machines belong to M07 (a farm); elsewhere the asset register is asked.
            'machine', 'vehicle', 'equipment' => self::hasMachines() ? 'agri.labor.machine.view' : 'core.asset.asset.view',
            // Batch 31 (M50.02): what came in for a flat is what its people paid.
            'flat' => 'community.building.charge.view',
            default => 'core.asset.asset.view',
        };
    }

    private static function hasMachines(): bool
    {
        return ($business = CurrentBusiness::get()) !== null && ModuleSwitch::on($business, 'M07');
    }

    /** The asset's own page: plot (Farm), machine (Machinery) or the asset register. */
    private function assetUrl(Asset $asset): ?string
    {
        $route = match ($asset->asset_type) {
            'land' => 'panel.plots.show',
            'machine', 'vehicle', 'equipment' => self::hasMachines() ? 'panel.machines.show' : 'panel.assets.show',
            default => 'panel.assets.show',
        };

        return Route::has($route) ? route($route, $asset) : null;
    }
}
