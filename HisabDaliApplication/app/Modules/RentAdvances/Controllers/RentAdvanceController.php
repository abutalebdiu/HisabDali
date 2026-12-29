<?php

namespace App\Modules\RentAdvances\Controllers;

use App\Http\Controllers\Controller;
use App\Models\Voucher;
use App\Modules\Cashbook\Support\MoneyAccounts;
use App\Modules\Labour\Support\WageBook;
use App\Modules\PrintTemplates\Support\PrintLayout;
use App\Modules\Properties\Controllers\RentPages;
use App\Modules\Properties\Support\RentLists;
use App\Modules\Properties\Support\RentSettings;
use App\Modules\RentAdvances\Requests\RentAdvanceRequest;
use App\Modules\RentAdvances\Support\Advances;
use App\Modules\RentAdvances\Support\Settlement;
use App\Modules\RentMoney\Support\RentBooks;
use App\Modules\RentMoney\Support\RentEntries;
use App\Modules\RentTerms\Support\TermWords;
use App\Modules\Tenants\Models\RentTenancy;
use App\Modules\Vouchers\Support\VoucherAccess;
use App\Support\BanglaInput;
use App\Support\Display;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

/**
 * M55.05 Advances (/panel/rent_advances): the list, one tenant's advance with
 * taking, giving back, using it for rent, undoing and receipts, the last
 * account of who leaves, and carrying the account to another unit. By hand:
 * an entry is a voucher and has no table of its own. Added by hand (batch
 * 34).
 */
class RentAdvanceController extends Controller
{
    use RentPages;

    public function index(Request $request): View
    {
        $business = self::business();
        $rows = Advances::rows($business);
        $words = self::words($request);
        $found = $rows->filter(fn (object $r) => self::fits($r->tenancy, $words))->values();

        return view('rent_advances::index', ['rows' => RentLists::page($found), 'found' => $found->count(), 'any' => $rows->isNotEmpty(), 'words' => $words, 'open' => Advances::open($business), 'total' => array_sum(array_filter(RentBooks::advances($business), fn (int $s) => $s > 0)), 'may' => self::may()]);
    }

    /** The list on paper; ?export=xlsx the file. */
    public function sheet(Request $request): View|Response
    {
        $excel = $request->query('export') === 'xlsx';
        abort_if($excel && ! self::may()['excel'], 403);
        $rows = Advances::rows(self::business());
        $sum = fn (int $p) => $p === 0 ? '' : TermWords::sum($p);
        $lines = $rows->map(fn (object $r, int $i) => ['no' => Display::number($i + 1), 'unit' => $r->tenancy->unit->fullLabel(), 'name' => (string) $r->tenancy->party?->name, 'agreed' => $sum($r->agreed), 'held' => $sum($r->held), 'left' => $sum($r->left)])->all();
        $lines[] = ['no' => '', 'unit' => (string) __('rent_advances.total'), 'name' => '', 'agreed' => '', 'held' => TermWords::sum((int) $rows->sum('held')), 'left' => ''];

        return RentLists::sheet(self::business(), $request->user(), 'rent_advances', ['no', 'unit', 'name', 'agreed', 'held', 'left'], $lines, route('panel.rent_advances.index'), $excel, true);
    }

    public function show(RentTenancy $tenancy): View
    {
        $tenancy->load(['party', 'unit.house']);
        $accounts = MoneyAccounts::options();
        $moves = array_reverse(array_values(array_filter(RentBooks::moves($tenancy), fn (array $m) => in_array($m['type'], Advances::TYPES, true))));

        return view('rent_advances::show', ['tenancy' => $tenancy, 'row' => Advances::row($tenancy), 'due' => RentBooks::due($tenancy), 'moves' => $moves, 'before' => RentEntries::startSums($tenancy), 'behind' => Advances::behind($tenancy),
            'accounts' => $accounts, 'account' => WageBook::defaultPaymentAccount($accounts), 'today' => RentSettings::today(), 'keys' => [(string) Str::uuid(), (string) Str::uuid(), (string) Str::uuid()], 'may' => self::may()]);
    }

    public function take(RentAdvanceRequest $request, RentTenancy $tenancy): RedirectResponse
    {
        return $this->money($request, $tenancy, 'take', fn (array $data, string $by) => RentEntries::advance($tenancy, (int) $request->paisa('amount'), $data, $by));
    }

    public function back(RentAdvanceRequest $request, RentTenancy $tenancy): RedirectResponse
    {
        return $this->money($request, $tenancy, 'back', fn (array $data, string $by) => RentEntries::advanceBack($tenancy, (int) $request->paisa('amount'), $data, $by));
    }

    public function using(RentAdvanceRequest $request, RentTenancy $tenancy): RedirectResponse
    {
        return $this->money($request, $tenancy, 'use', fn (array $data, string $by) => RentEntries::setOff($tenancy, (int) $request->paisa('amount'), $data, $by));
    }

    /** What stood before HisabDali put right. */
    public function start(RentAdvanceRequest $request, RentTenancy $tenancy): RedirectResponse
    {
        return $this->doing(function () use ($request, $tenancy) {
            RentEntries::startSums($tenancy) === [0, 0] || VoucherAccess::assertMayTakeBack();
            RentEntries::start($tenancy, (int) $request->paisa('before_advance'), (int) $request->paisa('before_due'), [], (string) $request->user()->getKey());

            return redirect()->route('panel.rent_advances.show', $tenancy)->with('success', __('rent_advances.done.start'));
        }, route('panel.rent_advances.show', $tenancy).'#start');
    }

    /** The receipt: 80 mm or A5, with a line to sign. */
    public function receipt(Request $request, string $entry): View
    {
        $business = self::business();
        $voucher = Advances::voucher($business, $entry, Advances::MONEY);
        $paper = $request->query('paper') === 'thermal80' ? 'thermal80' : 'a5';
        $tenancy = Advances::tenancyOf($business, $voucher);

        return view('rent_advances::print.receipt', ['layout' => ['show_signature' => false, 'language' => app()->getLocale()] + PrintLayout::for($business, 'invoice', paper: $paper), 'title' => __('rent_advances.receipt.'.$voucher->voucher_type), 'docNumber' => $voucher->number, 'docDate' => Display::date(CarbonImmutable::parse(substr((string) $voucher->getRawOriginal('voucher_date'), 0, 10))),
            'voucher' => $voucher, 'tenancy' => $tenancy, 'paper' => $paper, 'held' => $tenancy === null ? 0 : (int) (collect(RentBooks::moves($tenancy))->firstWhere('voucher_id', (string) $voucher->getKey())['advance_after'] ?? 0)]);
    }

    public function undo(string $entry): View
    {
        $business = self::business();
        $voucher = Advances::voucher($business, $entry);
        abort_unless($voucher->status === Voucher::POSTED, 404);

        return view('rent_advances::undo', ['voucher' => $voucher, 'tenancy' => Advances::tenancyOf($business, $voucher) ?? abort(404)]);
    }

    public function storeUndo(RentAdvanceRequest $request, string $entry): RedirectResponse
    {
        $business = self::business();
        $voucher = Advances::voucher($business, $entry);
        $tenancy = Advances::tenancyOf($business, $voucher) ?? abort(404);

        return $this->doing(function () use ($request, $voucher, $tenancy) {
            VoucherAccess::assertMayTakeBack();
            RentEntries::undo($voucher, (string) $request->validated('reason'), (string) $request->user()->getKey());

            return redirect()->route('panel.rent_advances.show', $tenancy)->with('success', __('rent_advances.done.undone'));
        }, $voucher->status === Voucher::POSTED ? route('panel.rent_advances.undo', $entry) : route('panel.rent_advances.show', $tenancy));
    }

    /** The last account of who leaves or left. */
    public function settle(RentTenancy $tenancy): View
    {
        $accounts = MoneyAccounts::options();

        return view('rent_advances::settle', ['tenancy' => $tenancy->load(['party', 'unit.house']), 's' => Settlement::of($tenancy), 'done' => Settlement::done($tenancy), 'accounts' => $accounts, 'account' => WageBook::defaultPaymentAccount($accounts), 'today' => RentSettings::today(), 'key' => (string) Str::uuid(), 'may' => self::may()]);
    }

    public function storeSettle(RentAdvanceRequest $request, RentTenancy $tenancy): RedirectResponse
    {
        return $this->doing(function () use ($request, $tenancy) {
            Settlement::settle($tenancy, ['now' => $request->paisa('now')] + $request->validated(), (string) $request->user()->getKey());

            return redirect()->route('panel.rent_advances.settle', $tenancy)->with('success', __('rent_advances.done.settled'));
        }, route('panel.rent_advances.settle', $tenancy));
    }

    /** The last account on A4, with lines for both to sign. */
    public function paper(RentTenancy $tenancy): View
    {
        $tenancy->load(['party', 'unit.house']);
        $done = Settlement::done($tenancy);

        return view('rent_advances::print.settle', ['layout' => ['show_signature' => false, 'language' => app()->getLocale()] + PrintLayout::for(self::business(), 'invoice', paper: 'a4'), 'title' => __('rent_advances.settle.paper'), 'docNumber' => implode(', ', $done['numbers'] ?? []), 'docDate' => Display::date(CarbonImmutable::parse($done['day'] ?? RentSettings::today())),
            'tenancy' => $tenancy, 'done' => $done, 's' => Settlement::of($tenancy)]);
    }

    /** The account goes along to the unit the tenant moved to. */
    public function carry(Request $request, RentTenancy $tenancy): RedirectResponse
    {
        $back = route('panel.rent_tenants.show', $tenancy);

        return $this->doing(function () use ($request, $tenancy, $back) {
            $behind = Advances::behind($tenancy);
            $behind === null || RentEntries::carry($behind->tenancy, $tenancy, [], (string) $request->user()->getKey());

            return redirect()->to($back)->with('success', __('rent_advances.done.carried'));
        }, $back);
    }

    /** @param callable(array<string, mixed>, string): Voucher $write */
    private function money(RentAdvanceRequest $request, RentTenancy $tenancy, string $what, callable $write): RedirectResponse
    {
        return $this->doing(function () use ($request, $tenancy, $what, $write) {
            $v = $request->validated();
            $voucher = $write(['day' => $v['day'], 'words' => $v['words'] ?? null, 'account_id' => $v['account_id'] ?? null, 'form_key' => $v['form_key']], (string) $request->user()->getKey());

            return redirect()->route('panel.rent_advances.show', $tenancy)->with('success', __('rent_advances.done.'.$what))->with('receipt', $what === 'use' ? null : (string) $voucher->getKey());
        }, route('panel.rent_advances.show', $tenancy).'#'.$what);
    }

    private static function fits(RentTenancy $tenancy, string $words): bool
    {
        return $words === '' || mb_stripos((string) $tenancy->party?->name, $words) !== false || mb_stripos((string) BanglaInput::digits($tenancy->unit->fullLabel()), (string) BanglaInput::digits($words)) !== false || mb_stripos((string) $tenancy->unit->number, $words) !== false;
    }
}
