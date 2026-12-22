<?php

namespace App\Modules\DailyDeposits\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\DailyDeposits\Requests\OldMoneyRequest;
use App\Modules\DailyDeposits\Support\DailySettings;
use App\Modules\DailyDeposits\Support\DayList;
use App\Modules\DailyDeposits\Support\Deposits;
use App\Modules\DailyDeposits\Support\DriverMoney;
use App\Modules\Drivers\Models\Driver;
use App\Modules\Ledger\Support\Money;
use App\Support\Access\CurrentBusiness;
use App\Support\BanglaInput;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\View\View;

/** M38.02 One driver: his days, dues, deposits and what is owed; old money he hands in. Added by hand (batch 21). */
class DriverDepositController extends Controller
{
    use Refuses;

    public function show(Request $request, Driver $driver): View
    {
        $business = CurrentBusiness::get();
        $driver->load('party');
        $today = DailySettings::today();
        $month = is_string($request->query('month')) ? trim((string) BanglaInput::digits($request->query('month'))) : '';
        $month = preg_match('/^20\d{2}-(0[1-9]|1[0-2])$/', $month) === 1 && $month <= substr($today, 0, 7) ? $month : substr($today, 0, 7);

        return view('daily_deposits::drivers.show', [
            'driver' => $driver, 'month' => $month, 'today' => $today, 'first' => DailySettings::firstOpenDay($business), 'book' => DayList::month($business, (string) $driver->party_id, $month),
            'now' => DriverMoney::due((string) $business->getKey(), (string) $driver->party_id), 'key' => (string) Str::uuid(),
            'accounts' => Deposits::accounts((string) $business->getKey())->mapWithKeys(fn ($a) => [(string) $a->getKey() => $a->label()])->all(),
        ]);
    }

    public function store(OldMoneyRequest $request, Driver $driver): RedirectResponse
    {
        return $this->doing(function () use ($request, $driver) {
            $business = CurrentBusiness::get();
            $account = Deposits::accounts((string) $business->getKey())->firstWhere('id', $request->validated('account_id'));

            if ($account === null) {
                return back()->withInput()->withErrors(['account_id' => __('daily_deposits.errors.account')]);
            }

            $deposit = Deposits::old($business, $driver->party, (string) $request->validated('day'), $request->paisa(), (string) $account->getKey(), (string) $request->validated('key'), (string) $request->user()->getKey());

            return redirect()->route('panel.daily_deposits.driver', [$driver, 'month' => $deposit->day->format('Y-m')])
                ->with('success', $deposit->wasRecentlyCreated ? __('daily_deposits.done.old', ['name' => $driver->displayName(), 'amount' => Money::show($deposit->amount_paisa)]) : __('daily_deposits.done.before'));
        }, 'amount');
    }
}
