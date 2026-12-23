<?php

namespace App\Modules\DailyDeposits\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\DailyDeposits\Models\DailyDay;
use App\Modules\DailyDeposits\Support\DailyException;
use App\Modules\DailyDeposits\Support\DailySettings;
use App\Modules\DailyDeposits\Support\DayBook;
use App\Modules\DailyDeposits\Support\Deposits;
use App\Modules\Ledger\Support\Money;
use App\Modules\Ledger\Support\PostingException;
use App\Modules\Vouchers\Support\VoucherException;
use App\Support\Access\CurrentBusiness;
use App\Support\BanglaInput;
use App\Support\FieldRules;
use Closure;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;

/**
 * M38.01 One row of the list: "did not run today", another amount for this
 * day, or back to the target. The buttons stand inside the form of the
 * whole list, so what was typed in the other rows is given back. Added by
 * hand (batch 21).
 */
class DailyDayController extends Controller
{
    public function stood(Request $request, DailyDay $dailyDay): RedirectResponse
    {
        $reason = (string) $this->typed($request, $dailyDay, 'reason');

        return $this->doing($request, $dailyDay, function (string $userId) use ($request, $dailyDay, $reason) {
            if (! in_array($reason, (array) DailySettings::get('stood_reasons'), true)) {
                throw new DailyException('stood_why', [], 'reason');
            }

            DayBook::stood(CurrentBusiness::get(), $dailyDay, $reason, $this->note($request, $dailyDay), $userId, $this->late($request));

            return __('daily_deposits.done.stood', ['name' => $dailyDay->party?->name]);
        });
    }

    public function change(Request $request, DailyDay $dailyDay): RedirectResponse
    {
        $amount = BanglaInput::number($this->typed($request, $dailyDay, 'due'));

        return $this->doing($request, $dailyDay, function (string $userId) use ($request, $dailyDay, $amount) {
            if (Validator::make(['due' => $amount], ['due' => ['required', ...FieldRules::money()]])->fails()) {
                throw new DailyException('amount', [], 'due');
            }

            DayBook::change(CurrentBusiness::get(), $dailyDay, Money::toPaisa((string) $amount), $this->note($request, $dailyDay), $userId, $this->late($request));

            return __('daily_deposits.done.changed', ['name' => $dailyDay->party?->name, 'amount' => Money::show(Money::toPaisa((string) $amount))]);
        });
    }

    public function again(Request $request, DailyDay $dailyDay): RedirectResponse
    {
        return $this->doing($request, $dailyDay, function (string $userId) use ($request, $dailyDay) {
            DayBook::again(CurrentBusiness::get(), $dailyDay, $userId, $this->late($request));

            return __('daily_deposits.done.again', ['name' => $dailyDay->party?->name]);
        });
    }

    private function typed(Request $request, DailyDay $row, string $field): mixed
    {
        $value = $request->input('rows.'.$row->getKey().'.'.$field);

        return is_string($value) ? trim($value) : null;
    }

    private function note(Request $request, DailyDay $row): ?string
    {
        $note = BanglaInput::text($this->typed($request, $row, 'note'));

        return is_string($note) && $note !== '' ? mb_substr($note, 0, (int) DailySettings::get('note')) : null;
    }

    /** Why a day that is over is written now: one box for the whole list (M38.05). */
    private function late(Request $request): ?string
    {
        $late = BanglaInput::text($request->input('late_reason'));

        return is_string($late) ? trim($late) : null;
    }

    /** @param Closure(string): string $do says what was done */
    private function doing(Request $request, DailyDay $row, Closure $do): RedirectResponse
    {
        $id = (string) $row->getKey();
        $rows = array_filter((array) $request->input('rows'), 'is_array');
        $back = redirect()->route('panel.daily_deposits.index', ['day' => $row->day->toDateString()])->withFragment('row-'.$id);

        try {
            $words = $do((string) $request->user()->getKey());
            // The reason and the other amount are written; the amounts of the list are not yet.
            unset($rows[$id]['reason'], $rows[$id]['due'], $rows[$id]['note']);

            return $back->withInput(['rows' => $rows, 'late_reason' => $this->late($request)])->with('success', $words);
        } catch (DailyException|VoucherException|PostingException $e) {
            return $back->withInput(['rows' => $rows, 'late_reason' => $this->late($request)])->withErrors(["rows.{$id}.day" => Deposits::words($e)] + ($e instanceof DailyException && $e->reason === 'late_reason' ? ['late_reason' => Deposits::words($e)] : []));
        }
    }
}
