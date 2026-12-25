<?php

namespace App\Modules\RentBills\Controllers;

use App\Http\Controllers\Controller;
use App\Models\Voucher;
use App\Modules\Cashbook\Support\MoneyAccounts;
use App\Modules\CoopSavings\Support\SheetList;
use App\Modules\Labour\Support\WageBook;
use App\Modules\PrintTemplates\Support\PrintLayout;
use App\Modules\Properties\Support\RentException;
use App\Modules\Properties\Support\RentSettings;
use App\Modules\RentBills\Models\RentMessage;
use App\Modules\RentBills\Requests\TakeRequest;
use App\Modules\RentBills\Support\RentBills;
use App\Modules\RentBills\Support\RentDues;
use App\Modules\RentBills\Support\RentSms;
use App\Modules\RentBills\Support\Taking;
use App\Modules\RentMoney\Support\RentBooks;
use App\Modules\RentMoney\Support\RentEntries;
use App\Modules\Tenants\Models\RentTenancy;
use App\Modules\Vouchers\Support\VoucherAccess;
use App\Support\FieldRules;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\View\View;

/** M55.03 Money from a tenant, its receipt on paper or by SMS, and taking it back. Written by hand: vouchers, no table (batch 34). */
class TakeController extends Controller
{
    use BillPages;

    public function create(Request $request): View
    {
        $business = self::business();
        $one = is_string($request->query('tenancy')) ? self::tenancy($request->query('tenancy')) : null;

        if ($one === null) {
            $accounts = RentBills::accounts($business);
            // Who lives here, and who left with something still open.
            $people = RentDues::tenancies($business)->filter(fn (RentTenancy $t) => $t->isNow() || ($accounts[RentBooks::key($t)]['due'] ?? 0) > 0)
                ->sort(fn (RentTenancy $a, RentTenancy $b) => strnatcasecmp($a->unit->fullLabel(), $b->unit->fullLabel()))->map(fn (RentTenancy $t) => (object) ['tenancy' => $t, 'due' => $accounts[RentBooks::key($t)]['due'] ?? 0])->values();

            return view('rent_bills::take.pick', ['people' => $people, 'may' => self::may()]);
        }

        $accounts = MoneyAccounts::options();

        return view('rent_bills::take.create', ['tenancy' => $one, 'account' => RentBills::account($one), 'accounts' => $accounts, 'cash' => WageBook::defaultPaymentAccount($accounts), 'today' => RentSettings::today(), 'key' => (string) Str::uuid(), 'may' => self::may()]);
    }

    public function store(TakeRequest $request): RedirectResponse
    {
        $tenancy = self::tenancy($request->validated('tenancy'));

        return $this->doing(function () use ($request, $tenancy) {
            $voucher = Taking::take($tenancy, $request->paisa(), $request->values(), (string) $request->user()->getKey());

            return redirect()->route('panel.rent_bills.receipt', $voucher)->with('success', __('rent_bills.done.taken', ['sum' => SheetList::sum((int) $voucher->total_paisa)]));
        }, route('panel.rent_bills.take', ['tenancy' => $tenancy->getKey()]));
    }

    /** What was taken in a month. */
    public function index(Request $request): View
    {
        $month = self::month($request);
        $all = RentDues::taken(self::business(), $month.'-01', CarbonImmutable::parse($month.'-01')->endOfMonth()->toDateString());

        return view('rent_bills::take.index', self::around($month) + ['vouchers' => $all, 'units' => RentDues::tenancies(self::business())->mapWithKeys(fn (RentTenancy $t) => [RentBooks::key($t) => $t->unit->fullLabel()])->all(), 'may' => self::may()]);
    }

    public function receipt(string $voucher): View
    {
        [$voucher, $tenancy] = self::found($voucher);
        $business = self::business();

        return view('rent_bills::take.receipt', ['voucher' => $voucher, 'tenancy' => $tenancy, 'after' => Taking::after($voucher, $tenancy), 'for' => Taking::coveredWords($voucher), 'text' => Taking::text($business, $voucher, $tenancy), 'may' => self::may(), 'sms' => RentSms::on($business, RentMessage::RECEIPT)]);
    }

    /** The receipt the tenant takes along, with a line to sign. */
    public function paper(Request $request, string $voucher): View
    {
        [$voucher, $tenancy] = self::found($voucher);
        $paper = $request->query('paper') === 'a5' ? 'a5' : 'thermal80';
        $layout = ['show_signature' => false] + PrintLayout::for(self::business(), 'receipt', null, $paper);

        return view('rent_bills::print.receipt', ['layout' => $layout, 'title' => __('rent_bills.receipt.title', [], $layout['language']), 'docNumber' => PrintLayout::num($layout, (string) $voucher->number), 'docDate' => PrintLayout::date($layout, $voucher->voucher_date), 'voucher' => $voucher, 'tenancy' => $tenancy, 'after' => Taking::after($voucher, $tenancy), 'paper' => $paper]);
    }

    /** The words and what they cost, before anything is sent. */
    public function sms(string $voucher): View
    {
        [$voucher, $tenancy] = self::found($voucher);

        return self::look($tenancy, RentMessage::RECEIPT, $voucher, route('panel.rent_bills.receipt', $voucher), route('panel.rent_bills.receipt.sms.send', $voucher));
    }

    public function sendSms(Request $request, string $voucher): RedirectResponse
    {
        [$voucher, $tenancy] = self::found($voucher);

        return $this->doing(function () use ($request, $voucher, $tenancy) {
            RentSms::send(self::business(), $tenancy, RentMessage::RECEIPT, $voucher, (string) $request->user()->getKey()) || throw new RentException('sms_failed', [], 'form', 'rent_bills');

            return redirect()->route('panel.rent_bills.receipt', $voucher)->with('success', __('rent_bills.done.sms'));
        }, route('panel.rent_bills.receipt.sms', $voucher));
    }

    public function undo(Request $request, string $voucher): RedirectResponse
    {
        [$voucher] = self::found($voucher);
        $reason = $request->validate(['reason' => ['required', 'string', 'min:3', ...FieldRules::shortText(200)]], attributes: (array) __('rent_bills.fields'))['reason'];

        return $this->doing(function () use ($request, $voucher, $reason) {
            VoucherAccess::assertMayTakeBack();
            RentEntries::undo($voucher, $reason, (string) $request->user()->getKey());

            return redirect()->route('panel.rent_bills.receipt', $voucher)->with('success', __('rent_bills.done.take_undone'));
        }, route('panel.rent_bills.receipt', $voucher));
    }

    public static function look(RentTenancy $tenancy, string $kind, ?Voucher $voucher, string $back, string $send): View
    {
        $business = self::business();
        $block = RentSms::block($business, $tenancy, $kind, $voucher);
        $body = match (true) {
            $block !== null && $block !== 'hours' => null,
            $kind === RentMessage::RECEIPT => RentSms::receipt($business, $voucher, $tenancy),
            default => RentSms::reminder($business, $tenancy, RentBooks::due($tenancy)),
        };

        return view('rent_bills::take.sms', ['tenancy' => $tenancy, 'kind' => $kind, 'block' => $block, 'body' => $body, 'cost' => $body === null ? null : RentSms::preview($business, $tenancy, $body), 'hours' => RentSms::hourWords(), 'back' => $back, 'send' => $send, 'may' => self::may()]);
    }

    /** @return array{0: Voucher, 1: RentTenancy} */
    private static function found(string $id): array
    {
        $voucher = Taking::find(self::business(), $id);

        return [$voucher, Taking::tenancyOf($voucher) ?? abort(404)];
    }
}
