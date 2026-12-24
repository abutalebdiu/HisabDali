<?php

namespace App\Modules\FlatCharges\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\CoopSavings\Support\SheetList;
use App\Modules\FlatCharges\Support\ChargeList;
use App\Modules\Flats\Support\FlatSettings;
use App\Modules\PrintTemplates\Support\PrintLayout;
use App\Modules\Reports\Support\ReportExport;
use App\Modules\Reports\Support\ReportPeriod;
use App\Support\Access\Access;
use App\Support\Audit\Audit;
use App\Support\Display;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

/** M50.02 Which flat owes how much since when, by age; paper, Excel and kind words to copy. SMS are sent from the notices (M50.05). Written by hand: worked out, no table (batch 31). */
class DuesController extends Controller
{
    use ChargePages;

    private const COLUMNS = ['flat', 'name', 'since', 'months', 'charge', 'reserve', 'extra', 'owed'];

    public function index(Request $request): View
    {
        $business = self::business();
        $today = FlatSettings::today();
        $words = self::words($request);
        $rows = self::owing($words);

        return view('flat_charges::dues', $this->page('dues') + ['ages' => array_filter(ChargeList::byAge($rows, $today), fn (Collection $c) => $c->isNotEmpty()), 'rows' => $rows, 'words' => $words, 'excel' => Access::allows('core.report.report.export'),
            'texts' => $rows->mapWithKeys(fn (object $r) => [$r->id => ChargeList::reminder($business, $r->flat, $r->state['owed'], $today)])->all()]);
    }

    /** The list on paper; ?export=xlsx the file. */
    public function paper(Request $request): View|Response
    {
        $business = self::business();
        $rows = self::owing(self::words($request));
        $table = $rows->map(fn (object $r) => ['flat' => $r->flat->label(), 'name' => (string) $r->party?->name, 'since' => SheetList::date($r->state['since']), 'months' => Display::number($r->state['months'])] + array_map(SheetList::sum(...), self::sums($r)))->all();
        $totals = ['flat' => (string) __('reports.total')] + array_map(fn (string $k) => SheetList::sum((int) $rows->sum(fn (object $r) => self::sums($r)[$k])), ['charge' => 'charge', 'reserve' => 'reserve', 'extra' => 'extra', 'owed' => 'owed']);

        if ($request->query('export') === 'xlsx') {
            abort_unless(Access::allows('core.report.report.export'), 403);
            Audit::record('community.building.charge.dues_exported', $business, summary: __('flat_charges.audit.dues_left', [], 'bn'), meta: ['flats' => $rows->count()], business: $business);

            return ReportExport::excel(['business' => $business, 'user' => $request->user(), 'title' => (string) __('flat_charges.dues.title'), 'period' => ReportPeriod::make('today', default: 'today'),
                'columns' => array_map(fn (string $k) => ['key' => $k, 'label' => (string) __('flat_charges.dues.columns.'.$k), 'money' => in_array($k, ['charge', 'reserve', 'extra', 'owed'], true), 'numeric' => ! in_array($k, ['flat', 'name', 'since'], true)], self::COLUMNS), 'rows' => $table, 'totals' => $totals, 'filters' => []], 'flat-dues.xlsx');
        }

        return view('flat_charges::print.dues', ['layout' => ['show_signature' => false, 'language' => app()->getLocale()] + PrintLayout::for($business, 'invoice', paper: 'a4'), 'title' => __('flat_charges.dues.title'), 'docNumber' => '', 'docDate' => Display::date(now('Asia/Dhaka')), 'rows' => $table, 'totals' => $totals, 'columns' => self::COLUMNS]);
    }

    /** @return Collection<int, object> as ChargeList::rows(), only flats that owe */
    private static function owing(string $words): Collection
    {
        return ChargeList::rows(self::business(), null, $words)->filter(fn (object $r) => $r->state['owed'] > 0)->values();
    }

    /** @return array{charge: int, reserve: int, extra: int, owed: int} */
    private static function sums(object $r): array
    {
        return ['charge' => $r->state['charge']['owed'], 'reserve' => $r->state['reserve']['owed'], 'extra' => (int) array_sum(array_column($r->state['extra'], 'owed')), 'owed' => $r->state['owed']];
    }
}
