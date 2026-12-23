<?php

namespace App\Modules\DailyDeposits\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\DailyDeposits\Models\DailyDeposit;
use App\Modules\DailyDeposits\Requests\ListRequest;
use App\Modules\DailyDeposits\Requests\ReverseRequest;
use App\Modules\DailyDeposits\Support\Backdated;
use App\Modules\DailyDeposits\Support\DailyException;
use App\Modules\DailyDeposits\Support\DailySettings;
use App\Modules\DailyDeposits\Support\DayBook;
use App\Modules\DailyDeposits\Support\DayList;
use App\Modules\DailyDeposits\Support\Deposits;
use App\Modules\DailyDeposits\Support\DriverMoney;
use App\Modules\DailyDeposits\Support\Roster;
use App\Modules\Ledger\Support\Money;
use App\Modules\PrintTemplates\Support\PrintLayout;
use App\Modules\Vouchers\Support\VoucherAccess;
use App\Modules\Vouchers\Support\VoucherSettings;
use App\Support\Access\CurrentBusiness;
use App\Support\BanglaInput;
use App\Support\Display;
use App\Support\FieldRules;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\View\View;

/** M38.02 The list of a day, writing deposits from it, one deposit with its receipt, taking one back. Added by hand (batch 21). */
class DailyDepositController extends Controller
{
    use Refuses;

    public function index(Request $request): View
    {
        $business = CurrentBusiness::get();
        $day = self::day($request->query('day'));
        // The due of the day is there even when the job of the morning did not run.
        $failed = DayBook::open($business, $day);
        $accounts = Deposits::accounts((string) $business->getKey());

        return view('daily_deposits::days.index', [
            'day' => $day, 'today' => DailySettings::today(), 'first' => DailySettings::firstOpenDay($business), 'open' => DailySettings::isOpen($business, $day), 'lock' => DailySettings::lockDate($business),
            'asks' => Backdated::asks($business, $day), 'lateDays' => Backdated::days($business, $day),
            'settings' => DailySettings::of($business), 'rows' => DayList::rows($business, $day), 'sums' => DayList::sums((string) $business->getKey(), $day),
            'accounts' => $accounts->mapWithKeys(fn ($a) => [(string) $a->getKey() => $a->label()])->all(), 'failed' => $failed,
        ]);
    }

    public function store(ListRequest $request): RedirectResponse
    {
        $business = CurrentBusiness::get();
        $day = (string) $request->validated('day');
        $typed = $request->typedRows();
        $back = redirect()->route('panel.daily_deposits.index', ['day' => $day]);

        // "Whole amount" without javascript: the box is filled in and shown again, nothing is written.
        if (is_string($fill = $request->input('fill')) && preg_match('/^([0-9a-f-]{36}):(\d{1,15})$/', $fill, $m) === 1) {
            return $back->withInput(['late_reason' => $request->input('late_reason'), 'rows' => array_replace_recursive((array) $request->input('rows'), [$m[1] => ['amount' => Display::number(self::short((int) $m[2]))]])])->withFragment('row-'.$m[1]);
        }

        if ($typed === []) {
            return $back->withErrors(['rows' => __('daily_deposits.errors.empty')]);
        }

        $late = $request->validated('late_reason');

        // Asked once for the whole list, with everything typed still there (M38.05). A day that cannot be written says so on its rows.
        if (DailySettings::isOpen($business, $day)) {
            try {
                Backdated::mark($business, $day, $late);
            } catch (DailyException $e) {
                return $back->withInput(['rows' => (array) $request->input('rows'), 'late_reason' => $late])->withErrors(['late_reason' => $e->userMessage()]);
            }
        }

        [$good, $errors] = $this->sort($business->getKey(), $typed);
        $done = Deposits::many($business, $day, $good, (string) $request->user()->getKey(), $late);
        $errors += $done['errors'];

        if ($errors !== []) {
            // Only what was not written comes back into the boxes.
            $back->withInput(['late_reason' => $late, 'rows' => array_intersect_key((array) $request->input('rows'), $errors)])
                ->withErrors(collect($errors)->mapWithKeys(fn (string $words, string $id) => ["rows.{$id}.amount" => $words])->all() + ['rows' => __('daily_deposits.some_failed', ['count' => Display::number(count($errors))])]);
        }

        if ($done['saved'] !== []) {
            $back->with('success', __('daily_deposits.done.saved', ['count' => Display::number(count($done['saved'])), 'amount' => Money::show(array_sum(array_map(fn (DailyDeposit $d) => $d->amount_paisa, $done['saved'])))]));
        } elseif ($done['before'] > 0) {
            $back->with('success', __('daily_deposits.done.before'));
        }

        return $back;
    }

    public function show(DailyDeposit $deposit): View
    {
        $deposit->load(['voucher.reverser:id,name', 'party', 'asset', 'account', 'creator:id,name', 'dailyDay']);

        return view('daily_deposits::days.deposit', [
            'deposit' => $deposit, 'label' => Roster::label($deposit->asset), 'after' => DriverMoney::after($deposit), 'papers' => DailySettings::PAPERS,
            'blocked' => VoucherAccess::ownerOnlyReverse() && ! VoucherAccess::isOwner() ? __('vouchers.owner_must_reverse') : null, 'reason' => VoucherSettings::range('reason'),
        ]);
    }

    /** Small paper of the counter, half a sheet or a whole one. */
    public function receipt(Request $request, DailyDeposit $deposit): View
    {
        $business = CurrentBusiness::get();
        $paper = in_array($request->query('paper'), DailySettings::PAPERS, true) ? (string) $request->query('paper') : DailySettings::of($business)['paper'];
        $layout = PrintLayout::for($business, 'receipt', null, $paper);
        $deposit->load(['voucher', 'party', 'asset', 'account', 'creator:id,name', 'dailyDay']);

        return view('daily_deposits::days.receipt', [
            'layout' => $layout, 'title' => __('daily_deposits.receipt.title', [], $layout['language']), 'docNumber' => (string) $deposit->voucher->number, 'docDate' => $deposit->day->format('d/m/Y'),
            'deposit' => $deposit, 'label' => Roster::label($deposit->asset), 'after' => DriverMoney::after($deposit), 'paper' => $paper, 'papers' => DailySettings::PAPERS,
        ]);
    }

    public function reverse(ReverseRequest $request, DailyDeposit $deposit): RedirectResponse
    {
        if (VoucherAccess::ownerOnlyReverse() && ! VoucherAccess::isOwner()) {
            return back()->with('error', __('vouchers.owner_must_reverse'));
        }

        return $this->doing(function () use ($request, $deposit) {
            Deposits::reverse(CurrentBusiness::get(), $deposit, (string) $request->validated('reason'), (string) $request->user()->getKey());

            return redirect()->route('panel.daily_deposits.show', $deposit)->with('success', __('daily_deposits.done.reversed'));
        }, 'reason');
    }

    /** The day of the address, today when it is none. */
    public static function day(mixed $given): string
    {
        $day = is_string($given) ? trim((string) BanglaInput::digits($given)) : '';

        return preg_match('/^20\d{2}-\d{2}-\d{2}$/', $day) === 1 && checkdate((int) substr($day, 5, 2), (int) substr($day, 8, 2), (int) substr($day, 0, 4)) && $day <= DailySettings::today() ? $day : DailySettings::today();
    }

    /** "700", or "700.50". */
    public static function short(int $paisa): string
    {
        return $paisa % 100 === 0 ? (string) intdiv($paisa, 100) : Money::toTaka($paisa);
    }

    /**
     * Amounts that are amounts, and what is wrong with the others.
     *
     * @param  array<string, array<string, mixed>>  $typed
     * @return array{0: array<string, array{amount: int, account_id: string, key: string, seen: ?int}>, 1: array<string, string>}
     */
    private function sort(string $businessId, array $typed): array
    {
        $accounts = Deposits::accounts($businessId)->map(fn ($a) => (string) $a->getKey())->all();
        [$good, $errors] = [[], []];

        foreach ($typed as $id => $row) {
            $check = Validator::make($row, ['amount' => ['required', ...FieldRules::money()]], [], ['amount' => __('daily_deposits.fields.amount')]);
            $account = (string) ($row['account_id'] ?? ($accounts[0] ?? ''));

            if ($check->fails()) {
                $errors[$id] = (string) $check->errors()->first('amount');
            } elseif (! in_array($account, $accounts, true)) {
                $errors[$id] = __('daily_deposits.errors.account');
            } else {
                $good[$id] = ['amount' => Money::toPaisa((string) $row['amount']), 'account_id' => $account, 'key' => (string) ($row['key'] ?? ''), 'seen' => preg_match('/^\d{1,18}$/', (string) ($row['seen'] ?? '')) === 1 ? (int) $row['seen'] : null];
            }
        }

        return [$good, $errors];
    }
}
