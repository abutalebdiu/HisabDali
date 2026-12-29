<?php

namespace App\Modules\CoachingCosts\Controllers;

use App\Http\Controllers\Controller;
use App\Models\Voucher;
use App\Models\VoucherLine;
use App\Modules\Cashbook\Support\MoneyAccounts;
use App\Modules\CoachingCosts\Requests\CoachingCostRequest;
use App\Modules\CoachingCosts\Support\Costs;
use App\Modules\CommunityPeople\Support\CommunitySettings;
use App\Modules\CoreReports\Support\Fmt;
use App\Modules\EduBatches\Models\EduBatch;
use App\Modules\EventCosts\Support\Costs as SupplierLists;
use App\Modules\Funds\Controllers\SaysNo;
use App\Modules\Labour\Support\WageBook;
use App\Modules\Ledger\Support\Money;
use App\Modules\Ledger\Support\SystemAccounts;
use App\Modules\Reports\Support\ReportExport;
use App\Modules\Reports\Support\ReportPeriod;
use App\Modules\Reports\Support\ReportRegistry;
use App\Modules\SchoolCosts\Support\Costs as SchoolCosts;
use App\Support\Access\Access;
use App\Support\BanglaInput;
use App\Support\Display;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

/** M74.05 "ভাড়া ও অন্য খরচ" (/panel/coaching_costs): a month, the big buttons and their short form, taking back, print and Excel. By hand and not from the generator: a cost is a voucher of the books and has no table of its own. Added by hand (batch 44). */
class CoachingCostController extends Controller
{
    use SaysNo;

    /** ?month=2026-12&kind=rent&batch=(id)&export=pdf|xlsx|csv */
    public function index(Request $request): View|Response
    {
        $business = self::business();
        $asked = is_string($request->query('month')) ? (string) BanglaInput::digits($request->query('month')) : '';
        $now = substr(CommunitySettings::today(), 0, 7);
        $month = preg_match('/^20\d{2}-(0[1-9]|1[0-2])$/', $asked) && $asked <= $now ? $asked : $now;
        $first = CarbonImmutable::parse($month.'-01');
        $until = $first->endOfMonth()->toDateString();
        $kind = $request->query('kind');
        $kind = is_string($kind) && isset(Costs::KINDS[$kind]) ? $kind : null;
        $batches = Costs::batches($business);
        $batch = is_string($request->query('batch')) ? $batches->get($request->query('batch')) : null;
        $list = Costs::list($business, $first->toDateString(), $until, $kind, $batch === null ? null : (string) $batch->operation_id);
        $format = $request->query('export');

        if (is_string($format) && $format !== '') {
            return $this->sheet($request, $list->get(), ReportPeriod::make('custom', $first->toDateString(), min($until, CommunitySettings::today())), $format, $kind, $batch);
        }

        return view('coaching_costs::index', [
            'month' => $first, 'isNow' => $month === $now, 'sums' => Costs::month($business, $month), 'kind' => $kind, 'batch' => $batch, 'batches' => $batches, 'costs' => $list->paginate(50)->withQueryString(),
            'may' => Access::allows('education.coaching.cost.record'), 'canOpen' => Access::allows('core.ledger.expense.view'), 'byOp' => $batches->mapWithKeys(fn (EduBatch $x) => [(string) $x->operation_id => $x->name()])->all(),
        ]);
    }

    /** ?kind=rent&batch=(id) */
    public function create(Request $request): View
    {
        $business = self::business();
        $kind = old('kind', $request->query('kind'));
        $kind = is_string($kind) && isset(Costs::KINDS[$kind]) ? $kind : null;

        // Without a button chosen the buttons themselves (the one of the first page leads here).
        if ($kind === null) {
            return view('coaching_costs::choose');
        }

        // Headings a centre needs, offered in the ordinary expense form too from now on.
        array_map(fn (string $code) => SystemAccounts::ensure($business, $code), Costs::SYSTEM);
        $accounts = MoneyAccounts::options();
        $batches = Costs::batches($business)->map(fn (EduBatch $x) => $x->name())->all();
        $batch = $request->query('batch');

        return view('coaching_costs::form', [
            'kind' => $kind, 'accounts' => $accounts, 'account' => WageBook::defaultPaymentAccount($accounts), 'headings' => $kind === 'other' ? SchoolCosts::headings($business) : [], 'suppliers' => SupplierLists::suppliers($business),
            'batches' => $batches, 'batch' => is_string($batch) && isset($batches[$batch]) ? $batch : null, 'today' => CommunitySettings::today(), 'key' => is_string(old('form_key')) ? old('form_key') : (string) Str::uuid(),
        ]);
    }

    public function store(CoachingCostRequest $request): RedirectResponse
    {
        return $this->trying(function () use ($request) {
            $voucher = Costs::write(self::business(), $request->details(), (string) $request->user()->getKey());
            $done = __('coaching_costs.done.written', ['sum' => Money::show((int) $voucher->total_paisa), 'number' => Display::digits((string) $voucher->number)]);

            return Access::allows('education.coaching.cost.view') ? redirect()->route('panel.coaching_costs.index', ['month' => $voucher->voucher_date->format('Y-m')])->with('success', $done) : redirect()->route('panel.coaching_costs.create')->with('success', $done);
        }, ['voucher_date' => 'day']);
    }

    public function undo(Request $request, Voucher $voucher): RedirectResponse
    {
        $request->merge(['why' => BanglaInput::text(is_string($request->input('why')) ? $request->input('why') : '')]);

        return $this->trying(function () use ($request, $voucher) {
            Costs::undo($voucher, (string) $request->input('why'), (string) $request->user()->getKey());

            return back()->with('success', __('coaching_costs.done.undone', ['number' => Display::digits((string) $voucher->number)]));
        }, ['reason' => 'why'], 'why');
    }

    /** The list of the page on paper or in a file; what was taken back is left out. @param iterable<Voucher> $costs */
    private function sheet(Request $request, iterable $costs, ReportPeriod $period, string $format, ?string $kind, ?EduBatch $batch): Response
    {
        $business = self::business();
        $names = Costs::batches($business)->mapWithKeys(fn (EduBatch $x) => [(string) $x->operation_id => $x->name()])->all();
        $columns = array_map(fn (string $k) => ['key' => $k, 'label' => (string) __('coaching_costs.columns.'.$k)] + ($k === 'sum' ? ['money' => true, 'align' => 'right'] : []), ['day', 'number', 'label', 'batch', 'party', 'words', 'sum']);
        $costs = collect($costs)->filter(fn (Voucher $v) => $v->isPosted());
        $rows = $costs->map(fn (Voucher $v) => ['day' => Display::date($v->voucher_date), 'number' => (string) $v->number, 'label' => self::label($v), 'batch' => $names[(string) $v->operation_id] ?? '', 'party' => (string) $v->party?->name, 'words' => (string) $v->notes, 'sum' => Fmt::money((int) $v->total_paisa)])->values()->all();
        $asked = array_filter([(string) __('coaching_costs.fields.kind') => $kind === null ? null : (string) __('coaching_costs.kinds.'.$kind), (string) __('coaching_costs.fields.batch') => $batch?->name()]);

        return ReportExport::respond($business, $request->user(), ReportRegistry::find('education.coaching.costs'), $period, $columns, $rows, ['day' => (string) __('reports.total'), 'sum' => Fmt::money((int) $costs->sum('total_paisa'))], $format, true, $asked);
    }

    /** What stands on the line, else its heading. */
    public static function label(Voucher $v): string
    {
        $kind = $v->metaValue('coaching_cost.kind');
        $line = $v->lines->firstWhere('line_kind', VoucherLine::ACCOUNT);

        return is_string($kind) && $kind !== 'other' && isset(Costs::KINDS[$kind]) ? (string) __('coaching_costs.kinds.'.$kind) : (trim((string) $line?->description) ?: (string) $line?->account?->label());
    }
}
