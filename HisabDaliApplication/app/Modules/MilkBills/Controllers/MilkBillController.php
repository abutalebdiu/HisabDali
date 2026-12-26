<?php

namespace App\Modules\MilkBills\Controllers;

use App\Http\Controllers\Controller;
use App\Models\Business;
use App\Modules\CoreReports\Support\Fmt;
use App\Modules\DairyMilk\Support\MilkSheet;
use App\Modules\LivestockBooks\Requests\UndoTradeRequest;
use App\Modules\MilkBills\Models\MilkBill;
use App\Modules\MilkBills\Requests\MakeBillsRequest;
use App\Modules\MilkBills\Support\BillMoney;
use App\Modules\MilkBills\Support\BillPaper;
use App\Modules\MilkBills\Support\MilkBills;
use App\Modules\MilkCustomers\Controllers\RefusesMilk;
use App\Modules\MilkCustomers\Models\MilkCustomer;
use App\Modules\MilkCustomers\Support\MilkSettings;
use App\Modules\Reports\Support\ReportAccess;
use App\Modules\Reports\Support\ReportExport;
use App\Modules\Reports\Support\ReportPeriod;
use App\Modules\Reports\Support\ReportRegistry;
use App\Modules\Vouchers\Support\VoucherAccess;
use App\Support\Access\Access;
use App\Support\Access\CurrentBusiness;
use App\Support\BanglaInput;
use App\Support\Display;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

/** M58.05 Bills of milk: the month, making many in one press, one bill, papers, taking one back. Added by hand (batch 36): a process, no list with a form of the generator. */
class MilkBillController extends Controller
{
    use RefusesMilk;

    public const REPORT = 'agri.livestock.milk_bills';

    public function index(Request $request): View|Response
    {
        $b = $this->business();
        $month = $this->month($request);
        [$from, $last] = $this->ends($month);
        $all = $this->bills($from, $last);
        $money = BillMoney::of($b, $all);
        $sums = $this->sums($all, $money);
        $state = in_array($request->query('state'), ['due', 'paid', 'undone'], true) ? $request->query('state') : null;
        $bills = $all->filter(fn (MilkBill $m) => match ($state) {
            'due' => in_array($money[(string) $m->getKey()]['state'], ['due', 'part'], true), null => $money[(string) $m->getKey()]['state'] !== 'undone', default => $money[(string) $m->getKey()]['state'] === $state,
        })->values();
        $entry = ReportRegistry::find(self::REPORT);

        if (filled($format = $request->query('export')) && is_string($format)) {
            return $this->file($request, $entry, $month, $bills, $money, $format);
        }

        $today = MilkSettings::today();
        $before = MilkBills::firstOpen($b, $from);
        $at = CarbonImmutable::parse($from);

        return view('milk_bills::index', [
            'month' => $month, 'before' => $at->subMonth()->format('Y-m'), 'after' => $month < substr($today, 0, 7) ? $at->addMonth()->format('Y-m') : null, 'bills' => $bills, 'money' => $money, 'sums' => $sums, 'state' => $state, 'undone' => $all->count() - $sums['n'],
            'open' => MilkBills::open($b, $from, min($last, $today)), 'older' => $before === null ? null : ['from' => $before] + MilkBills::open($b, $before, $at->subDay()->toDateString()), 'from' => $from, 'to' => min($last, $today),
            'formats' => $bills->isEmpty() ? [] : ReportAccess::exportFormats($b, $request->user(), $entry), 'mayManage' => Access::allows('agri.livestock.milk.manage'),
        ]);
    }

    /** Which days, then the customers with milk on no bill and their sums; one press makes the bills. */
    public function create(Request $request): View
    {
        $b = $this->business();
        $today = MilkSettings::today();
        $from = $this->dayOf(old('from', $request->query('from')), CarbonImmutable::parse($today)->startOfMonth()->toDateString());
        $to = $this->dayOf(old('to', $request->query('to')), $today);
        $customer = is_string($request->query('customer')) && Str::isUuid($request->query('customer')) ? $request->query('customer') : null;
        $long = $from > $to || CarbonImmutable::parse($from)->diffInDays(CarbonImmutable::parse($to)) >= MilkSettings::get('bill_days');
        $rows = $long ? [] : MilkBills::preview($b, $from, $to, $customer);
        $first = CarbonImmutable::parse($today)->startOfMonth();

        return view('milk_bills::create', [
            'from' => $from, 'to' => $to, 'today' => $today, 'rows' => $rows, 'long' => $long, 'customer' => $customer === null ? null : MilkCustomer::query()->with('party')->find($customer), 'formKey' => (string) Str::uuid(), 'unasked' => $rows === [] ? [] : MilkBills::unasked($b, $from, $to),
            'choices' => ['this_month' => [$first->toDateString(), $today], 'last_month' => [$first->subMonth()->toDateString(), $first->subDay()->toDateString()], 'week' => [CarbonImmutable::parse($today)->subDays(6)->toDateString(), $today]],
        ]);
    }

    public function store(MakeBillsRequest $request): RedirectResponse
    {
        return $this->doing(function () use ($request) {
            [$from, $to] = [(string) $request->validated('from'), (string) $request->validated('to')];
            MilkBills::checkDays($from, $to);
            $out = MilkBills::make($this->business(), $from, $to, $request->rows(), (string) $request->validated('form_key'), (string) $request->user()->getKey());
            $said = $out['made'] === [] ? [] : ['success' => __('milk_bills.made', ['n' => Display::number(count($out['made']))])];

            if ($out['refused'] !== []) {
                return redirect()->route('panel.milk_bills.create', ['from' => $from, 'to' => $to])->withInput()->with($said + ['error' => __('milk_bills.not_made', ['n' => Display::number(count($out['refused']))]), 'refused' => $out['refused']]);
            }

            return (count($out['made']) === 1 ? redirect()->route('panel.milk_bills.show', $out['made'][0]) : redirect()->route('panel.milk_bills.index', ['month' => substr($to, 0, 7)]))->with($said);
        });
    }

    public function show(string $bill): View
    {
        $b = $this->business();
        $m = $this->find($bill);
        $money = BillMoney::of($b, collect([$m]))[(string) $m->getKey()];

        return view('milk_bills::show', [
            'bill' => $m, 'money' => $money, 'lines' => BillPaper::lines($b, [$m])[(string) $m->getKey()], 'message' => BillPaper::message($b, $m, $money), 'mayUndo' => ! $m->isUndone() && Access::allows('agri.livestock.money.reverse'),
            'shares' => Access::allows('agri.livestock.profit.view') && $m->trade->voucher ? $m->trade->voucher->lines->where('line_kind', 'account')->whereNotNull('asset_id') : collect(),
        ]);
    }

    /** One bill on paper. */
    public function paper(string $bill): View
    {
        $m = $this->find($bill);
        abort_if($m->isUndone(), 404);

        return $this->papers(collect([$m]), route('panel.milk_bills.show', $m));
    }

    /** All bills of a month that stand, in the order of the round, two on a page where they fit. */
    public function all(Request $request): View
    {
        $month = $this->month($request);
        $bills = $this->bills(...$this->ends($month))->reject(fn (MilkBill $m) => $m->isUndone())->sortBy(fn (MilkBill $m) => [$m->customer->round_no, $m->to_on->toDateString()])->values();

        return $this->papers($bills, route('panel.milk_bills.index', ['month' => $month]));
    }

    public function undo(UndoTradeRequest $request, string $bill): RedirectResponse
    {
        $m = $this->find($bill);

        if (($no = VoucherAccess::stopTakeBack()) !== null) {
            return $no;
        }

        return $this->doing(function () use ($request, $m) {
            MilkBills::undo($m, (string) $request->validated('reason'), (string) $request->user()->getKey());

            return redirect()->route('panel.milk_bills.show', $m)->with('success', __('milk_bills.undone_done'));
        });
    }

    // ------------------------------------------------------------------ steps

    /** @param Collection<int, MilkBill> $bills */
    private function papers(Collection $bills, string $back): View
    {
        $b = $this->business();

        return view('milk_bills::print', ['layout' => MilkSheet::layout($b), 'title' => __('milk_bills.paper.title'), 'docNumber' => '', 'docDate' => Display::date(CarbonImmutable::now('Asia/Dhaka')), 'bills' => $bills, 'money' => BillMoney::of($b, $bills), 'lines' => BillPaper::lines($b, $bills), 'back' => $back]);
    }

    /** Bills whose last day lies in these days. @return Collection<int, MilkBill> */
    private function bills(string $from, string $to): Collection
    {
        return MilkBill::query()->whereBetween('to_on', [$from, $to])->with(['trade.voucher', 'customer.party'])->orderByDesc('to_on')->orderByDesc('created_at')->get();
    }

    /** @param array<string, array{paid: int, owed: int, due: int, state: string}> $money @return array{n: int, litres: float, total: int, paid: int, owed: int} */
    private function sums(Collection $bills, array $money): array
    {
        $stand = $bills->reject(fn (MilkBill $m) => $m->isUndone());
        $of = array_intersect_key($money, $stand->keyBy(fn (MilkBill $m) => (string) $m->getKey())->all());

        return ['n' => $stand->count(), 'litres' => round((float) $stand->sum('litres'), 2), 'total' => (int) $stand->sum('total_paisa'), 'paid' => array_sum(array_column($of, 'paid')), 'owed' => array_sum(array_column($of, 'owed'))];
    }

    private function file(Request $request, array $entry, string $month, Collection $bills, array $money, string $format): Response
    {
        [$from, $last] = $this->ends($month);
        $c = fn (string $key, bool $paisa = false, string $align = 'left') => ['key' => $key, 'label' => __('milk_bills.columns.'.$key), 'money' => $paisa, 'align' => $paisa ? 'right' : $align];
        $sums = $this->sums($bills, $money);

        return ReportExport::respond($this->business(), $request->user(), $entry, ReportPeriod::make('custom', $from, min($last, MilkSettings::today())), [$c('name'), $c('days'), $c('number'), $c('litres', false, 'right'), $c('gross', true), $c('less', true), $c('total', true), $c('paid', true), $c('owed', true), $c('state')],
            $bills->map(fn (MilkBill $m) => ['name' => $m->customer->party->name, 'days' => BillPaper::period($m), 'number' => (string) $m->trade->voucher?->number, 'litres' => MilkSheet::plain($m->litres), 'gross' => Fmt::money($m->gross_paisa), 'less' => Fmt::money($m->less_paisa), 'total' => Fmt::money($m->total_paisa), 'paid' => Fmt::money($money[(string) $m->getKey()]['paid']), 'owed' => Fmt::money($money[(string) $m->getKey()]['owed']), 'state' => __('milk_bills.states.'.$money[(string) $m->getKey()]['state'])])->all(),
            $bills->isEmpty() ? null : ['name' => __('milk_bills.sum'), 'litres' => MilkSheet::plain($sums['litres']), 'total' => Fmt::money($sums['total']), 'paid' => Fmt::money($sums['paid']), 'owed' => Fmt::money($sums['owed'])], $format, true, []);
    }

    private function find(string $id): MilkBill
    {
        Str::isUuid($id) || abort(404);

        return MilkBill::query()->with(['trade.voucher.lines', 'trade.undoer:id,name', 'customer.party', 'creator:id,name'])->findOrFail($id);
    }

    private function month(Request $request): string
    {
        $month = is_string($request->query('month')) ? (string) BanglaInput::digits($request->query('month')) : '';
        $now = substr(MilkSettings::today(), 0, 7);

        return preg_match('/^20\d{2}-(0[1-9]|1[0-2])$/', $month) === 1 && $month <= $now ? $month : $now;
    }

    /** @return array{0: string, 1: string} */
    private function ends(string $month): array
    {
        return [$month.'-01', CarbonImmutable::parse($month.'-01')->endOfMonth()->toDateString()];
    }

    private function dayOf(mixed $day, string $else): string
    {
        $day = is_string($day) ? trim((string) BanglaInput::digits($day)) : '';

        return preg_match('/^20\d{2}-\d{2}-\d{2}$/', $day) === 1 && checkdate((int) substr($day, 5, 2), (int) substr($day, 8, 2), (int) substr($day, 0, 4)) && $day <= MilkSettings::today() ? $day : $else;
    }

    private function business(): Business
    {
        return CurrentBusiness::get();
    }
}
