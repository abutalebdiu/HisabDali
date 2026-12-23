<?php

namespace App\Modules\DailyDeposits\Controllers;

use App\Http\Controllers\Controller;
use App\Models\Asset;
use App\Models\Business;
use App\Modules\DailyDeposits\Models\DailyDay;
use App\Modules\DailyDeposits\Models\DailyLetOff;
use App\Modules\DailyDeposits\Requests\OldMoneyRequest;
use App\Modules\DailyDeposits\Support\Arrears;
use App\Modules\DailyDeposits\Support\DailySettings;
use App\Modules\DailyDeposits\Support\DayList;
use App\Modules\DailyDeposits\Support\Deposits;
use App\Modules\DailyDeposits\Support\DriverMoney;
use App\Modules\DailyDeposits\Support\LetOffs;
use App\Modules\DailyDeposits\Support\Roster;
use App\Modules\Drivers\Models\Driver;
use App\Modules\Ledger\Support\Money;
use App\Modules\Vouchers\Support\VoucherAccess;
use App\Support\Access\Access;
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
            ...$this->letting($request, $business, $driver),
            'accounts' => Deposits::accounts((string) $business->getKey())->mapWithKeys(fn ($a) => [(string) $a->getKey() => $a->label()])->all(),
        ]);
    }

    /** M38.03, M38.04 What he owes by day, what can be let off or given up, and what was. @return array<string, mixed> */
    private function letting(Request $request, Business $business, Driver $driver): array
    {
        $id = (string) $business->getKey();
        $party = (string) $driver->party_id;
        $parts = Arrears::of($id, [$party])[$party] ?? [];
        $kinds = array_values(array_filter(DailyLetOff::KINDS, fn (string $k) => Access::allows('transport.collection.'.$k.'.create')));
        $owner = VoucherAccess::isOwner();
        $vehicles = Asset::query()->withoutGlobalScope('business')->where('business_id', $id)->whereIn('id', DailyDay::query()->withoutGlobalScope('business')->where('business_id', $id)->where('party_id', $party)->select('asset_id'))->get()
            ->mapWithKeys(fn (Asset $a) => [(string) $a->getKey() => Roster::label($a)])->all();

        return [
            'parts' => $parts, 'kinds' => $kinds, 'vehicles' => $vehicles, 'gone' => LetOffs::writtenOff($id, [$party])[$party] ?? 0,
            'limits' => $owner || ! in_array(DailyLetOff::WAIVER, $kinds, true) ? null : LetOffs::limits($business, $party),
            'lets' => DailyLetOff::query()->withoutGlobalScope('business')->where('business_id', $id)->where('party_id', $party)->with(['voucher.reverser:id,name', 'creator:id,name', 'dailyDay', 'asset'])->orderByDesc('created_at')->limit(30)->get(),
            'let' => is_string($request->query('let')) && in_array($request->query('let'), array_column($parts, 'row'), true) ? $request->query('let') : null,
            'blocked' => VoucherAccess::ownerOnlyReverse() && ! $owner ? __('vouchers.owner_must_reverse') : null, 'lateAsk' => (int) DailySettings::of($business)['late_ask'] === 1,
        ];
    }

    public function store(OldMoneyRequest $request, Driver $driver): RedirectResponse
    {
        return $this->doing(function () use ($request, $driver) {
            $business = CurrentBusiness::get();
            $account = Deposits::accounts((string) $business->getKey())->firstWhere('id', $request->validated('account_id'));

            if ($account === null) {
                return back()->withInput()->withErrors(['account_id' => __('daily_deposits.errors.account')]);
            }

            $deposit = Deposits::old($business, $driver->party, (string) $request->validated('day'), $request->paisa(), (string) $account->getKey(), (string) $request->validated('key'), (string) $request->user()->getKey(), $request->validated('late_reason'));

            return redirect()->route('panel.daily_deposits.driver', [$driver, 'month' => $deposit->day->format('Y-m')])
                ->with('success', $deposit->wasRecentlyCreated ? __('daily_deposits.done.old', ['name' => $driver->displayName(), 'amount' => Money::show($deposit->amount_paisa)]) : __('daily_deposits.done.before'));
        }, 'amount');
    }
}
