<?php

namespace App\Modules\EduFees\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Cashbook\Support\MoneyAccounts;
use App\Modules\CoopSavings\Support\SheetList;
use App\Modules\EduFees\Models\EduReceipt;
use App\Modules\EduFees\Models\EduReceiptLine;
use App\Modules\EduFees\Requests\FeeRequest;
use App\Modules\EduFees\Support\Charges;
use App\Modules\EduFees\Support\FeeSettings;
use App\Modules\EduFees\Support\Receipts;
use App\Modules\EduStudents\Models\EduStudent;
use App\Modules\EduStudents\Support\Houses;
use App\Modules\EduStudents\Support\Students;
use App\Modules\Labour\Support\WageBook;
use App\Modules\Parties\Models\Party;
use App\Modules\PrintTemplates\Support\PrintLayout;
use App\Modules\Vouchers\Support\VoucherAccess;
use App\Support\BanglaInput;
use App\Support\Display;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\View\View;

/** M73.02, M74.02 Money of a guardian taken for all his children, receipts, and taking one back. Written by hand: vouchers, no list-and-form page (batch 43). */
class EduReceiptController extends Controller
{
    use FeePages;

    /** ?ahead=3: three months that are not asked yet stand in the list too. */
    public function create(Request $request, string $party): View
    {
        [$business, $house] = [self::business(), self::house()];
        [$guardian, $children] = $this->family($party);
        $ids = $children->map(fn (EduStudent $s) => (string) $s->getKey())->all();
        $months = max(0, min((int) FeeSettings::get('ahead_max'), (int) BanglaInput::digits(is_scalar($a = old('ahead', $request->query('ahead'))) ? (string) $a : '0')));
        $states = Charges::state($business, $house, $ids);
        $ahead = $months > 0 ? Receipts::ahead($business, $house, $children->filter->isHere()->map(fn (EduStudent $s) => (string) $s->getKey())->values()->all(), $months) : [];
        $rows = collect($ids)->mapWithKeys(fn (string $id) => [$id => [...array_values(array_filter($states[$id]['rows'], fn (array $r) => $r['owed'] > 0)), ...($ahead[$id] ?? [])]])->all();
        $accounts = MoneyAccounts::options();

        return self::page('take', 'index', ['guardian' => $guardian, 'children' => $children, 'rows' => $rows, 'owed' => array_sum(array_column($states, 'owed')), 'total' => (int) collect($rows)->flatten(1)->sum('owed'), 'months' => $months, 'aheadMax' => (int) FeeSettings::get('ahead_max'),
            'accounts' => $accounts, 'account' => WageBook::defaultPaymentAccount($accounts), 'today' => Charges::today(), 'key' => (string) Str::uuid()]);
    }

    public function store(FeeRequest $request, string $party): RedirectResponse
    {
        [$guardian] = $this->family($party);

        return $this->doing(function () use ($request, $guardian) {
            // The same form again: its receipt is there, and what it paid is not owed any more.
            $key = strtolower((string) $request->validated('form_key'));

            if (($before = Receipts::query(self::business(), self::house())->where('form_key', $key)->first()) !== null) {
                return redirect()->to(self::to('fees.receipt', $before))->with('success', __('edu_fees.done.taken', ['sum' => SheetList::sum($before->amount_paisa)]));
            }

            $sums = array_filter($request->sums()) ?: Receipts::spread(self::business(), self::house(), $guardian, (int) $request->paisa('total'), (int) ($request->validated('ahead') ?? 0));
            $receipt = Receipts::take(self::business(), self::house(), $guardian, $sums, ['account_id' => (string) $request->validated('account_id'), 'day' => (string) $request->validated('day'), 'key' => $key], (string) $request->user()->getKey());

            return redirect()->to(self::to('fees.receipt', $receipt))->with('success', __('edu_fees.done.taken', ['sum' => SheetList::sum($receipt->amount_paisa)]));
        });
    }

    /** The newest first; of one day with ?day=, of one guardian with ?party=. */
    public function index(Request $request): View
    {
        $day = (string) BanglaInput::digits(is_string($request->query('day')) ? $request->query('day') : '');
        $day = preg_match('/^20\d\d-(0[1-9]|1[0-2])-(0[1-9]|[12]\d|3[01])$/', $day) === 1 && checkdate((int) substr($day, 5, 2), (int) substr($day, 8, 2), (int) substr($day, 0, 4)) ? $day : null;
        $party = self::asked($request, 'party');

        return self::page('receipts', 'receipts', ['day' => $day, 'party' => $party, 'today' => Charges::today(), 'takings' => $day === null ? [] : Receipts::takings(self::business(), self::house(), $day),
            'receipts' => Receipts::query(self::business(), self::house())->when($day !== null, fn ($q) => $q->where('day', $day))->when($party !== null, fn ($q) => $q->where('party_id', $party))->with(['party', 'voucher', 'lines.charge.student.current.group'])->orderByDesc('day')->orderByDesc('created_at')->orderBy('id')->paginate((int) FeeSettings::get('per_page'))->withQueryString()]);
    }

    public function show(string $receipt): View
    {
        $receipt = self::own($receipt);

        return self::page('receipt', 'receipts', ['receipt' => $receipt, 'lines' => self::lines($receipt), 'owed' => self::owed($receipt), 'text' => self::text($receipt), 'mayUndo' => self::mayUndo()]);
    }

    /** Two on a page: one for the guardian, one for the office; ?paper=thermal80 one small slip. */
    public function paper(Request $request, string $receipt): View
    {
        $receipt = self::own($receipt);
        $paper = $request->query('paper') === 'thermal80' ? 'thermal80' : 'a4';
        $layout = PrintLayout::for(self::business(), 'receipt', null, $paper);

        return self::page('print.receipt', 'receipts', ['layout' => $layout, 'title' => Houses::say(self::house(), 'edu_fees.receipt.title', [], $layout['language']), 'docNumber' => PrintLayout::num($layout, $receipt->number()), 'docDate' => PrintLayout::date($layout, $receipt->day), 'receipt' => $receipt, 'lines' => self::lines($receipt), 'owed' => self::owed($receipt), 'paper' => $paper]);
    }

    public function undo(FeeRequest $request, string $receipt): RedirectResponse
    {
        $receipt = self::own($receipt);

        return $this->doing(function () use ($request, $receipt) {
            VoucherAccess::assertMayTakeBack();
            Receipts::undo($receipt, (string) __('edu_fees.undo_why.'.$request->validated('reason'), [], 'bn'), (string) $request->user()->getKey());

            return redirect()->to(self::to('fees.receipt', $receipt))->with('success', __('edu_fees.done.undone'));
        });
    }

    /** The guardian and his children of this house, or 404. @return array{0: Party, 1: \Illuminate\Support\Collection<int, EduStudent>} */
    private function family(string $id): array
    {
        $guardian = Party::query()->withoutGlobalScope('business')->where('business_id', self::business()->getKey())->find($id) ?? abort(404);
        $children = Students::of($guardian, self::house())->toBase();
        abort_if($children->isEmpty(), 404);

        return [$guardian, $children];
    }

    private static function own(string $id): EduReceipt
    {
        return Receipts::find(self::business(), self::house(), $id) ?? abort(404);
    }

    /** By child. @return \Illuminate\Support\Collection<string, \Illuminate\Support\Collection<int, EduReceiptLine>> */
    private static function lines(EduReceipt $receipt): \Illuminate\Support\Collection
    {
        return $receipt->lines->toBase()->sortBy(fn (EduReceiptLine $l) => [$l->charge->student->number, ($l->charge->month ?? $l->charge->due_on)->toDateString(), $l->charge->title])->groupBy(fn (EduReceiptLine $l) => (string) $l->charge->student_id);
    }

    /** What the children of this guardian owe now. */
    private static function owed(EduReceipt $receipt): int
    {
        return array_sum(array_column(Charges::ofGuardian($receipt->party, (string) $receipt->house), 'owed'));
    }

    /** Words for WhatsApp: class and roll, never the name of a child. */
    private static function text(EduReceipt $receipt): string
    {
        $owed = self::owed($receipt);

        return (string) __('edu_fees.receipt.text', ['business' => self::business()->name, 'number' => Display::digits($receipt->number()), 'date' => Display::date($receipt->day), 'sum' => SheetList::sum($receipt->amount_paisa),
            'parts' => self::lines($receipt)->map(fn ($c) => $c->first()->charge->student->plain().': '.$c->map(fn (EduReceiptLine $l) => $l->charge->label().' '.SheetList::sum($l->amount_paisa))->implode('; '))->implode("\n"),
            'after' => $owed > 0 ? __('edu_fees.receipt.text_owed', ['sum' => SheetList::sum($owed)]) : __('edu_fees.receipt.text_clear')]);
    }
}
