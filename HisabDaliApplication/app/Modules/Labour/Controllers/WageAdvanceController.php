<?php

namespace App\Modules\Labour\Controllers;

use App\Http\Controllers\Controller;
use App\Models\Voucher;
use App\Modules\ConLabour\Support\WorkerAdvances;
use App\Modules\Labour\Models\Worker;
use App\Modules\Labour\Requests\ReasonRequest;
use App\Modules\Labour\Requests\WageAdvanceRequest;
use App\Modules\Labour\Support\WageBook;
use App\Modules\Labour\Support\WageDues;
use App\Modules\Labour\Support\WageMoney;
use App\Modules\Labour\Support\WageMoneyException;
use App\Modules\Ledger\Support\Money;
use App\Modules\PrintTemplates\Support\PrintLayout;
use App\Modules\ProfitLoss\Support\ProfitPeriod;
use App\Modules\Vouchers\Support\VoucherAccess;
use App\Modules\Vouchers\Support\Vouchers;
use App\Support\Access\CurrentBusiness;
use App\Support\Audit\Audit;
use App\Support\BanglaInput;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Pagination\Paginator;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

/**
 * M07.03 Advances of workers and wages still owed (PG-A27 "বাকি ও অগ্রিম"):
 * the list with print and CSV, an advance given, money of it that came back,
 * advance and wages set off, one advance with its way back. Written by hand:
 * the papers are vouchers, there is no table of its own to list and edit
 * (batch 50).
 */
class WageAdvanceController extends Controller
{
    public function index(Request $request): View
    {
        ['rows' => $rows, 'all' => $all] = $list = $this->list($request);
        $per = (int) config('hisabdali.lists.per_page');
        $page = Paginator::resolveCurrentPage();

        return view('labour::wage_advances.index', $list + [
            'page' => (new LengthAwarePaginator($rows->forPage($page, $per)->values(), $rows->count(), $per, $page, ['path' => Paginator::resolveCurrentPath()]))->withQueryString(),
            'totals' => ['owed' => $all->sum('owed'), 'advance' => $all->sum('advance')],
            'employees' => array_flip(WorkerAdvances::employees((string) CurrentBusiness::id(), $rows->map(fn (array $r) => (string) $r['worker']->party_id)->all())),
            'fiscal' => ProfitPeriod::fyStart($list['today']),
        ]);
    }

    /** The list on the business's own print sheet. */
    public function paper(Request $request): View
    {
        $list = $this->list($request);
        $layout = PrintLayout::for(CurrentBusiness::get(), 'receipt', null, 'a4');

        return view('labour::wage_advances.paper', $list + ['layout' => ['show_signature' => false] + $layout, 'paper' => 'a4', 'title' => __('wage_advances.title', [], $layout['language']), 'docNumber' => '', 'docDate' => Carbon::parse($list['from'])->format('d/m/Y').' - '.Carbon::parse($list['to'])->format('d/m/Y')]);
    }

    /** Names and sums, never a mobile number (FR-M07.03-15). */
    public function csv(Request $request): StreamedResponse
    {
        ['rows' => $rows, 'from' => $from, 'to' => $to] = $this->list($request);
        Audit::record('agri.labor.dues.exported', null, summary: __('wage_advances.audit_exported', [], 'bn'), meta: ['rows' => $rows->count(), 'from' => $from, 'to' => $to]);

        return response()->streamDownload(function () use ($rows) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            \App\Support\Csv::put($out, array_map(fn (string $key) => __('wage_advances.columns.'.$key), ['name', 'owed', 'oldest', 'advance', 'since', 'net', 'billed', 'paid', 'given', 'back']));

            foreach ($rows as $r) {
                $name = $r['worker']->name();
                // A name that starts like a formula stays a name in Excel.
                \App\Support\Csv::put($out, [preg_match('/^[=+\-@\t\r]/', $name) ? "'".$name : $name, Money::toTaka($r['owed']), (string) $r['oldest'], Money::toTaka($r['advance']), (string) $r['since'], Money::toTaka($r['net']), ...array_map(fn (string $k) => Money::toTaka($r[$k]), ['billed', 'paid', 'given', 'back'])]);
            }

            fclose($out);
        }, 'wages-owed-'.$from.'-'.$to.'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    public function create(Request $request): View
    {
        return $this->form($request, 'give');
    }

    public function store(WageAdvanceRequest $request): RedirectResponse
    {
        $worker = $request->worker();

        return $this->doing($request, fn () => WageMoney::give($worker, $request->money()), fn (Voucher $v) => redirect()->route('panel.workers.show', $worker)
            ->with('success', __('wage_advances.saved', ['name' => $worker->name(), 'amount' => Money::show((int) $v->total_paisa), 'total' => Money::show(WageMoney::outOf($worker))])));
    }

    public function back(Request $request): View
    {
        return $this->form($request, 'back');
    }

    public function backStore(WageAdvanceRequest $request): RedirectResponse
    {
        $worker = $request->worker();

        return $this->doing($request, fn () => WageMoney::back($worker, $request->money()), fn (Voucher $v) => redirect()->route('panel.workers.show', $worker)
            ->with('success', __('wage_advances.returned', ['name' => $worker->name(), 'amount' => Money::show((int) $v->total_paisa), 'left' => Money::show(WageMoney::outOf($worker))])));
    }

    /** "অগ্রিম মিলিয়ে নিন": says first what is taken off (MSG-M07.03-05). */
    public function settle(Worker $worker): View|RedirectResponse
    {
        $worker->load('party');
        $sum = WageMoney::settleSum($worker);

        return $sum === 0 ? redirect()->route('panel.wage_advances.index')->with('error', __('wage_advances.errors.nothing_to_settle', ['name' => $worker->name()])) : view('labour::wage_advances.settle', [
            'worker' => $worker, 'sum' => $sum, 'out' => WageMoney::outOf($worker), 'owed' => max(0, WageBook::shown((string) $worker->business_id, [(string) $worker->party_id])[(string) $worker->party_id] ?? 0), 'key' => (string) Str::uuid(),
        ]);
    }

    public function settleStore(Request $request, Worker $worker): RedirectResponse
    {
        $data = $request->validate(['seen' => ['required', 'integer', 'min:1'], 'key' => ['required', 'uuid']]);
        $worker->load('party');

        return $this->doing($request, fn () => WageMoney::settle($worker, (int) $data['seen'], $this->today(), $data['key']), fn ($payment) => redirect()->route('panel.workers.show', $worker)
            ->with('success', __('wage_advances.settled', ['name' => $worker->name(), 'amount' => Money::show((int) $payment->deduct_paisa)])));
    }

    public function show(Voucher $voucher): View
    {
        $this->mustBeOurs($voucher);
        $voucher->load(['party', 'lines.account', 'creator']);

        return view('labour::wage_advances.show', ['voucher' => $voucher, 'worker' => Worker::query()->where('party_id', $voucher->party_id)->with('party')->first(), 'given' => $voucher->voucher_type === 'wage_advance']);
    }

    public function reverse(ReasonRequest $request, Voucher $voucher): RedirectResponse
    {
        $this->mustBeOurs($voucher);

        return VoucherAccess::stopTakeBack() ?? $this->doing($request, fn () => Vouchers::reverse($voucher, $request->validated('reason')), fn () => redirect()->route('panel.wage_advances.show', $voucher)->with('success', __('wage_advances.reversed')));
    }

    // ------------------------------------------------------------------ steps

    private function mustBeOurs(Voucher $voucher): void
    {
        abort_unless(in_array($voucher->voucher_type, ['wage_advance', 'advance_return'], true), 404);
    }

    private function form(Request $request, string $way): View
    {
        // Money can still come back from somebody who left (FR-M07.03-14).
        $workers = Worker::query()->when($way !== 'back', fn ($q) => $q->active())->with('party')->get()->sortBy(fn (Worker $w) => $w->name());
        $ids = $workers->map(fn (Worker $w) => (string) $w->party_id)->values()->all();
        $out = WageMoney::out((string) CurrentBusiness::id(), $ids);
        // Money comes back only from who has something out; an employee has his advances with his salary.
        $not = $way === 'back' ? [] : array_flip(WorkerAdvances::employees((string) CurrentBusiness::id(), $ids));
        $workers = $workers->filter(fn (Worker $w) => $way === 'back' ? isset($out[(string) $w->party_id]) : ! isset($not[(string) $w->party_id]))->keyBy(fn (Worker $w) => (string) $w->party_id);
        $picked = is_string($request->query('worker')) ? $workers->get($request->query('worker')) : null;
        $accounts = WageBook::paymentAccounts();

        return view('labour::wage_advances.form', [
            'way' => $way, 'workers' => $workers->map(fn (Worker $w) => $w->name())->all(), 'out' => $out, 'owed' => WageBook::shown((string) CurrentBusiness::id(), $workers->keys()->all()), 'picked' => $picked,
            'accounts' => $accounts, 'defaultAccount' => WageBook::defaultPaymentAccount($accounts), 'today' => $this->today(), 'key' => (string) Str::uuid(),
        ]);
    }

    /** @param \Closure(): mixed $do @param \Closure(mixed): RedirectResponse $then */
    private function doing(Request $request, \Closure $do, \Closure $then): RedirectResponse
    {
        try {
            $done = $do();
        } catch (WageMoneyException $e) {
            // The answer goes back with the button of the question, not by itself.
            return back()->withInput($request->except(['owed_seen', 'large_seen', ...($e->rule === 'form_used' ? ['key'] : [])]))->withErrors([$e->field => $e->userMessage()])->with('wage_ask', $e->ask);
        } catch (Throwable $e) {
            return ($text = Vouchers::message($e)) === null ? throw $e : back()->withInput()->with('error', $text);
        }

        return $then($done);
    }

    /** @return array{rows: Collection<int, array<string, mixed>>, all: Collection<int, array<string, mixed>>, from: string, to: string, state: ?string, search: string, today: string} */
    private function list(Request $request): array
    {
        $today = $this->today();
        $from = $this->day($request->query('from')) ?? Carbon::parse($today)->startOfMonth()->toDateString();
        $to = $this->day($request->query('to')) ?? $today;
        [$from, $to] = $from <= $to ? [$from, $to] : [$to, $from];
        $state = in_array($request->query('state'), WageDues::STATES, true) ? $request->query('state') : null;
        $search = is_string($request->query('q')) ? trim($request->query('q')) : '';
        $all = WageDues::rows((string) CurrentBusiness::id(), $from, $to);

        return ['rows' => WageDues::only($all, $state, $search), 'all' => $all, 'from' => $from, 'to' => $to, 'state' => $state, 'search' => $search, 'today' => $today];
    }

    private function day(mixed $value): ?string
    {
        $day = is_string($value) ? (string) BanglaInput::digits($value) : '';

        return preg_match('/^(20\d{2})-(\d{2})-(\d{2})$/', $day, $m) === 1 && checkdate((int) $m[2], (int) $m[3], (int) $m[1]) ? $day : null;
    }

    private function today(): string
    {
        return Carbon::now('Asia/Dhaka')->toDateString();
    }
}
