<?php

namespace App\Modules\RentBills\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\CoopSavings\Support\SheetList;
use App\Modules\MessMoney\Support\Months;
use App\Modules\PrintTemplates\Support\PrintLayout;
use App\Modules\Properties\Support\Houses;
use App\Modules\Properties\Support\RentException;
use App\Modules\Properties\Support\RentLists;
use App\Modules\Properties\Support\RentSettings;
use App\Modules\RentBills\Models\RentMessage;
use App\Modules\RentBills\Requests\TakeRequest;
use App\Modules\RentBills\Support\RentBills;
use App\Modules\RentBills\Support\RentDues;
use App\Modules\RentBills\Support\RentSms;
use App\Modules\RentMoney\Support\RentBooks;
use App\Modules\RentMoney\Support\RentEntries;
use App\Support\Access\Access;
use App\Support\Display;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

/** M55.03 Who owes how much, the account of one tenant, a reminder, and letting off a rest. Written by hand: worked out from the books, no table (batch 34). */
class RentDueController extends Controller
{
    use BillPages;

    public function index(Request $request): View
    {
        $house = self::house($request);
        $late = $request->query('show') === 'late';
        $rows = RentDues::rows(self::business(), $house, $late);

        return view('rent_bills::dues.index', ['groups' => $rows->groupBy(fn (object $r) => (string) $r->tenancy->unit->house?->label())->sortKeys(SORT_NATURAL), 'sum' => (int) $rows->sum('due'), 'count' => $rows->count(), 'house' => $house, 'houses' => Houses::options(self::business()), 'late' => $late,
            'loose' => count(RentDues::loose(self::business())), 'texts' => $rows->mapWithKeys(fn (object $r) => [(string) $r->tenancy->getKey() => RentDues::text(self::business(), $r)])->all(), 'sms' => RentSms::on(self::business(), RentMessage::REMINDER), 'may' => self::may()]);
    }

    /** On paper; ?export=xlsx the file. */
    public function paper(Request $request): View|Response
    {
        $excel = $request->query('export') === 'xlsx';
        abort_if($excel && ! self::may()['excel'], 403);
        $rows = RentDues::rows(self::business(), $house = self::house($request), $late = $request->query('show') === 'late');
        $table = $rows->values()->map(fn (object $r, int $i) => ['no' => Display::number($i + 1), 'unit' => $r->tenancy->unit->fullLabel(), 'name' => (string) $r->tenancy->party?->name, 'since' => $r->since === null ? (string) __('rent_bills.for.before') : SheetList::date($r->since), 'months' => Display::number($r->months), 'due' => SheetList::sum($r->due)])->all();
        $table[] = ['no' => '', 'unit' => (string) __('reports.total'), 'name' => '', 'since' => '', 'months' => '', 'due' => SheetList::sum((int) $rows->sum('due'))];

        return RentLists::sheet(self::business(), $request->user(), 'rent_dues', ['no', 'unit', 'name', 'since', 'months', 'due'], $table, route('panel.rent_dues.index', array_filter(['house' => $house, 'show' => $late ? 'late' : null])), $excel, true);
    }

    /** The account of one tenant: what moved, what is open. */
    public function show(string $tenancy): View
    {
        $tenancy = self::tenancy($tenancy);
        $may = self::may();
        $row = RentDues::row($tenancy, RentBills::account($tenancy));

        return view('rent_bills::dues.show', ['placeable' => $may['bill_record'] ? RentDues::placeable(self::business(), $tenancy) : 0, 'loose' => RentDues::loose(self::business())[(string) $tenancy->party_id] ?? 0, 'tenancy' => $tenancy, 'row' => $row, 'moves' => array_reverse(self::moves($tenancy)), 'may' => $may, 'text' => $row->due > 0 ? RentDues::text(self::business(), $row) : null, 'sms' => RentSms::on(self::business(), RentMessage::REMINDER) || RentSms::on(self::business(), RentMessage::RECEIPT),
            'remind' => RentSms::on(self::business(), RentMessage::REMINDER), 'yes' => RentSms::agreed(self::business(), (string) $tenancy->party_id), 'missing' => RentBills::missing($tenancy, RentSettings::today())]);
    }

    public function accountPaper(Request $request, string $tenancy): View|Response
    {
        $tenancy = self::tenancy($tenancy);
        $excel = $request->query('export') === 'xlsx';
        abort_if($excel && ! self::may()['excel'], 403);
        $rows = array_map(fn (array $m) => ['date' => SheetList::date($m['day']), 'what' => $m['words'], 'number' => Display::digits((string) $m['number']), 'bill' => $m['due'] > 0 ? SheetList::sum($m['due']) : '', 'paid' => $m['due'] < 0 ? SheetList::sum(-$m['due']) : '', 'after' => self::standing($m['due_after'])], self::moves($tenancy));

        if ($excel) {
            return RentLists::sheet(self::business(), $request->user(), 'rent_account', ['date', 'what', 'number', 'bill', 'paid', 'after'], $rows, route('panel.rent_dues.show', $tenancy), true, true);
        }

        return view('rent_bills::print.account', ['layout' => ['show_signature' => false, 'language' => app()->getLocale()] + PrintLayout::for(self::business(), 'invoice', paper: 'a4'), 'title' => __('rent_account.title'), 'docNumber' => '', 'docDate' => Display::date(now('Asia/Dhaka')), 'tenancy' => $tenancy, 'rows' => $rows, 'due' => RentBooks::due($tenancy)]);
    }

    public function remind(string $tenancy): View
    {
        $tenancy = self::tenancy($tenancy);

        return TakeController::look($tenancy, RentMessage::REMINDER, null, route('panel.rent_dues.show', $tenancy), route('panel.rent_dues.remind.send', $tenancy));
    }

    public function sendReminder(Request $request, string $tenancy): RedirectResponse
    {
        $tenancy = self::tenancy($tenancy);

        return $this->doing(function () use ($request, $tenancy) {
            RentSms::send(self::business(), $tenancy, RentMessage::REMINDER, null, (string) $request->user()->getKey()) || throw new RentException('sms_failed', [], 'form', 'rent_bills');

            return redirect()->route('panel.rent_dues.show', $tenancy)->with('success', __('rent_bills.done.sms'));
        }, route('panel.rent_dues.remind', $tenancy));
    }

    /** The tenant said yes to SMS about his rent, or no more. */
    public function agree(Request $request, string $tenancy): RedirectResponse
    {
        $tenancy = self::tenancy($tenancy);
        RentSms::agree($tenancy, $request->boolean('yes'), (string) $request->user()->getKey());

        return redirect()->route('panel.rent_dues.show', $tenancy)->with('success', __('rent_bills.done.'.($request->boolean('yes') ? 'sms_yes' : 'sms_no')));
    }

    public function letOff(string $tenancy): View|RedirectResponse
    {
        $tenancy = self::tenancy($tenancy);
        $due = RentBooks::due($tenancy);

        return $due <= 0 ? redirect()->route('panel.rent_dues.show', $tenancy) : view('rent_bills::dues.let_off', ['tenancy' => $tenancy, 'due' => $due, 'today' => RentSettings::today(), 'key' => (string) Str::uuid(), 'may' => self::may()]);
    }

    public function storeLetOff(TakeRequest $request, string $tenancy): RedirectResponse
    {
        $tenancy = self::tenancy($tenancy);

        return $this->doing(function () use ($request, $tenancy) {
            RentEntries::letOff($tenancy, $request->paisa(), $request->values(), (string) $request->user()->getKey());

            return redirect()->route('panel.rent_dues.show', $tenancy)->with('success', __('rent_bills.done.let_off', ['sum' => SheetList::sum($request->paisa())]));
        }, RentBooks::due($tenancy) > 0 ? route('panel.rent_dues.let_off', $tenancy) : route('panel.rent_dues.show', $tenancy));
    }

    /** Money of a general page is set against the oldest bills of this unit (batch 51). */
    public function place(Request $request, string $tenancy): RedirectResponse
    {
        $tenancy = self::tenancy($tenancy);
        $key = $request->validate(['form_key' => ['required', 'uuid']])['form_key'];

        return $this->doing(function () use ($request, $tenancy, $key) {
            $paisa = RentDues::placeable(self::business(), $tenancy);

            if ($paisa > 0) {
                RentEntries::place($tenancy, $paisa, ['form_key' => $key], (string) $request->user()->getKey());
            }

            return redirect()->route('panel.rent_dues.show', $tenancy)->with('success', __($paisa > 0 ? 'rent_dues.placed' : 'rent_dues.nothing_to_place', ['sum' => SheetList::sum($paisa)]));
        }, route('panel.rent_dues.show', $tenancy));
    }

    public function undoPlace(Request $request, string $tenancy, string $voucher): RedirectResponse
    {
        $tenancy = self::tenancy($tenancy);
        $voucher = \App\Modules\RentBills\Support\Taking::find(self::business(), $voucher, 'rent_move');
        abort_unless($voucher->metaValue('from_general') && (string) $voucher->party_id === (string) $tenancy->party_id && (string) $voucher->asset_id === (string) $tenancy->unit_id, 404);

        return $this->doing(function () use ($request, $tenancy, $voucher) {
            \App\Modules\Vouchers\Support\VoucherAccess::assertMayTakeBack();
            RentEntries::undo($voucher, (string) __('rent_bills.reasons.placed', [], 'bn'), (string) $request->user()->getKey());

            return redirect()->route('panel.rent_dues.show', $tenancy)->with('success', __('rent_dues.place_undone'));
        }, route('panel.rent_dues.show', $tenancy));
    }

    /** Letting off was a mistake. */
    public function undoLetOff(Request $request, string $tenancy, string $voucher): RedirectResponse
    {
        $tenancy = self::tenancy($tenancy);
        $voucher = \App\Modules\RentBills\Support\Taking::find(self::business(), $voucher, 'rent_let_off');
        abort_unless((string) $voucher->party_id === (string) $tenancy->party_id && (string) $voucher->asset_id === (string) $tenancy->unit_id, 404);

        return $this->doing(function () use ($request, $tenancy, $voucher) {
            \App\Modules\Vouchers\Support\VoucherAccess::assertMayTakeBack();
            RentEntries::undo($voucher, (string) __('rent_bills.reasons.let_off', [], 'bn'), (string) $request->user()->getKey());

            return redirect()->route('panel.rent_dues.show', $tenancy)->with('success', __('rent_bills.done.let_off_undone'));
        }, route('panel.rent_dues.show', $tenancy));
    }

    public static function standing(int $due): string
    {
        return match (true) {
            $due > 0 => (string) __('rent_account.owes', ['sum' => SheetList::sum($due)]),
            $due < 0 => (string) __('rent_account.ahead', ['sum' => SheetList::sum(-$due)]),
            default => (string) __('rent_account.clear'),
        };
    }

    /** Only what moved on what he owes; the advance itself has its own page, and who may not see it is not told that something came from it. @return list<array<string, mixed>> */
    private static function moves(\App\Modules\Tenants\Models\RentTenancy $tenancy): array
    {
        $moves = array_values(array_filter(RentBooks::moves($tenancy), fn (array $m) => $m['due'] !== 0));
        $bills = RentBills::query(self::business())->whereIn('voucher_id', array_filter(array_column($moves, 'voucher_id')))->get(['id', 'voucher_id', 'month', 'kind'])->keyBy('voucher_id');

        $types = Access::allows('home.rent.advance.view') ? [...RentEntries::TYPES, 'rent_general'] : array_diff([...RentEntries::TYPES, 'rent_general'], ['rent_set_off', 'rent_advance', 'rent_advance_back']);

        return array_map(function (array $m) use ($bills, $types) {
            $bill = $bills[$m['voucher_id']] ?? null;

            return $m + ['bill' => $bill, 'words' => $bill !== null ? __('rent_bills.options.kind.'.$bill->kind).', '.Months::label($bill->month) : (string) __('rent_account.types.'.(in_array($m['type'], $types, true) ? $m['type'] : 'other'))];
        }, $moves);
    }
}
