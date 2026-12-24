<?php

namespace App\Modules\FlatCharges\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Cashbook\Support\MoneyAccounts;
use App\Modules\CoopSavings\Support\SheetList;
use App\Modules\FlatCharges\Models\FlatReceipt;
use App\Modules\FlatCharges\Requests\ChargeRequest;
use App\Modules\FlatCharges\Support\ChargeList;
use App\Modules\FlatCharges\Support\Charges;
use App\Modules\FlatCharges\Support\Fines;
use App\Modules\FlatCharges\Support\Taking;
use App\Modules\Flats\Models\Flat;
use App\Modules\Flats\Models\FlatPerson;
use App\Modules\Flats\Support\Flats;
use App\Modules\Flats\Support\FlatSettings;
use App\Modules\Funds\Support\Funds;
use App\Modules\Labour\Support\WageBook;
use App\Modules\PrintTemplates\Support\PrintLayout;
use App\Modules\Vouchers\Support\VoucherAccess;
use App\Support\Access\Access;
use App\Support\BanglaInput;
use App\Support\Display;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Str;
use Illuminate\View\View;

/** M50.02 Money of flats: of one, of many in one press; receipts, and taking back. Written by hand: vouchers, no list-and-form page (batch 31). */
class TakeController extends Controller
{
    use ChargePages;

    public function create(Flat $flat): View
    {
        abort_unless($flat->isActive(), 404);
        $business = self::business();
        $flat->load('peopleNow.party');
        $today = FlatSettings::today();
        $state = Charges::state($flat);
        $accounts = MoneyAccounts::options();

        return view('flat_charges::take', $this->page('sheet') + ['flat' => $flat, 'state' => $state, 'ask' => ChargeList::ask($state, $today), 'fine' => Fines::ask(Fines::rule($business), $state, $today), 'payer' => Flats::payer($flat),
            'people' => $flat->peopleNow->mapWithKeys(fn (FlatPerson $p) => [(string) $p->party_id => $p->party?->name.' ('.$p->kindLabel().')'])->all(), 'accounts' => $accounts, 'account' => WageBook::defaultPaymentAccount($accounts), 'today' => $today, 'key' => (string) Str::uuid()]);
    }

    public function store(ChargeRequest $request, Flat $flat): RedirectResponse
    {
        return $this->doing(function () use ($request, $flat) {
            $v = $request->validated();
            $receipt = Taking::take(self::business(), [(string) $flat->getKey() => ['sum' => $request->paisa('sum'), 'fine' => $request->paisa('fine'), 'why' => $v['why'] ?? null, 'party_id' => $v['party_id'] ?? null, 'only' => $v['only'] ?? null]],
                self::form($request), (string) $request->user()->getKey())->first();

            return redirect()->to(self::to($receipt))->with('success', __('flat_charges.done.taken_one', ['flat' => $flat->label(), 'sum' => SheetList::sum($receipt->fresh()->paisa())]));
        }, route('panel.flat_charges.take', $flat));
    }

    public function sheet(Request $request): View
    {
        $day = self::day($request);
        $words = self::words($request);
        $all = ChargeList::rows(self::business(), $day, $words);
        $page = LengthAwarePaginator::resolveCurrentPage();
        $accounts = MoneyAccounts::options();

        return view('flat_charges::sheet', $this->page('sheet') + ['rows' => (new LengthAwarePaginator($all->forPage($page, ChargeList::PAGE)->values(), $all->count(), ChargeList::PAGE, $page, ['path' => LengthAwarePaginator::resolveCurrentPath()]))->withQueryString(),
            'day' => $day, 'words' => $words, 'accounts' => $accounts, 'account' => WageBook::defaultPaymentAccount($accounts), 'formKey' => (string) Str::uuid()]);
    }

    public function storeSheet(ChargeRequest $request): RedirectResponse
    {
        $day = (string) $request->validated('day');

        return $this->doing(function () use ($request, $day) {
            $receipts = Taking::take(self::business(), $request->rows(), self::form($request), (string) $request->user()->getKey());
            $sum = FlatReceipt::query()->whereKey($receipts->pluck('id')->all())->with('vouchers.lines.account')->get()->sum(fn (FlatReceipt $r) => $r->paisa());

            return redirect()->to(Access::allows('community.building.charge.view') ? route('panel.flat_charges.receipts', ['day' => $day]) : route('panel.flat_charges.sheet'))->with('success', __('flat_charges.done.taken', ['n' => Display::number($receipts->count()), 'sum' => SheetList::sum((int) $sum)]));
        }, route('panel.flat_charges.sheet', array_filter(['day' => $day, 'q' => $request->query('q'), 'page' => $request->query('page')])));
    }

    /** What was taken, the newest first; of one day with ?day=. */
    public function receipts(Request $request): View
    {
        $day = $request->query('day') === null ? null : self::day($request);

        return view('flat_charges::receipts', $this->page('receipts') + ['day' => $day, 'receipts' => FlatReceipt::query()->when($day !== null, fn ($q) => $q->where('day', $day))->with(['flat', 'party', 'vouchers.lines.account'])->orderByDesc('day')->orderByDesc('created_at')->paginate((int) FlatSettings::get('per_page'))->withQueryString()]);
    }

    public function receipt(FlatReceipt $receipt): View
    {
        $receipt->load(['flat', 'party', 'account', 'writer', 'vouchers.lines.account']);

        return view('flat_charges::receipt', $this->page('receipts') + ['receipt' => $receipt, 'parts' => $receipt->parts(), 'text' => self::text($receipt), 'funds' => Funds::names(self::business()), 'mayUndo' => self::mayUndo()]);
    }

    /** The slip for who paid: small or A5. */
    public function slip(Request $request, FlatReceipt $receipt): View
    {
        $receipt->load(['flat', 'party', 'account', 'writer', 'vouchers.lines.account']);
        $paper = $request->query('paper') === 'a5' ? 'a5' : 'thermal80';
        $layout = PrintLayout::for(self::business(), 'receipt', null, $paper);

        return view('flat_charges::print.receipt', ['layout' => $layout, 'title' => __('flat_charges.receipt.title', [], $layout['language']), 'docNumber' => PrintLayout::num($layout, $receipt->number()), 'docDate' => PrintLayout::date($layout, $receipt->day), 'receipt' => $receipt, 'parts' => $receipt->parts(), 'paper' => $paper, 'state' => Charges::state($receipt->flat)]);
    }

    public function undo(ChargeRequest $request, FlatReceipt $receipt): RedirectResponse
    {
        return $this->doing(function () use ($request, $receipt) {
            VoucherAccess::assertMayTakeBack();
            Taking::undo($receipt, (string) $request->validated('reason'), (string) $request->user()->getKey());

            return redirect()->route('panel.flat_charges.receipt', $receipt)->with('success', __('flat_charges.done.undone'));
        }, route('panel.flat_charges.receipt', $receipt));
    }

    /** Words for WhatsApp or SMS about one receipt. */
    private static function text(FlatReceipt $receipt): string
    {
        $state = Charges::state($receipt->flat);
        $parts = $receipt->parts()->map(fn (object $p) => ($p->kind === Charges::EXTRA && $p->words ? $p->words : Charges::kind($p->kind).($p->words && $p->kind !== Charges::EXTRA ? ' ('.$p->words.')' : '')).': '.SheetList::sum($p->paisa))->implode("\n");

        return (string) __('flat_charges.receipt.text', ['business' => self::business()->name, 'flat' => $receipt->flat->label(), 'date' => Display::date($receipt->day), 'sum' => SheetList::sum($receipt->paisa()), 'parts' => $parts,
            'after' => $state['owed'] > 0 ? __('flat_charges.receipt.text_owed', ['sum' => SheetList::sum($state['owed'])]) : ($state['ahead'] > 0 ? __('flat_charges.receipt.text_ahead', ['sum' => SheetList::sum($state['ahead'])]) : __('flat_charges.receipt.text_clear'))]);
    }

    /** @return array{account_id: string, day: string, key: string, note: ?string} */
    private static function form(ChargeRequest $request): array
    {
        return ['account_id' => (string) $request->validated('account_id'), 'day' => (string) $request->validated('day'), 'key' => $request->key(), 'note' => $request->validated('note')];
    }

    /** Who may only take money goes back to the sheet. */
    private static function to(FlatReceipt $receipt): string
    {
        return Access::allows('community.building.charge.view') ? route('panel.flat_charges.receipt', $receipt) : route('panel.flat_charges.sheet');
    }

    /** A day of the address, not later than today; today when it is none. */
    private static function day(Request $request): string
    {
        $today = FlatSettings::today();
        $day = (string) BanglaInput::digits(is_string($request->query('day')) ? $request->query('day') : '');

        return preg_match('/^20\d\d-(0[1-9]|1[0-2])-(0[1-9]|[12]\d|3[01])$/', $day) === 1 && checkdate((int) substr($day, 5, 2), (int) substr($day, 8, 2), (int) substr($day, 0, 4)) && $day <= $today ? $day : $today;
    }
}
