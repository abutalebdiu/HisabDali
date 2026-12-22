<?php

namespace App\Modules\BuyerEntries\Support;

use App\Models\Account;
use App\Models\Business;
use App\Models\Membership;
use App\Models\User;
use App\Modules\Billing\Support\Subscriptions;
use App\Modules\BuyerEntries\Models\BuyerEntry;
use App\Modules\Cashbook\Support\CashbookSettings;
use App\Modules\Cashbook\Support\MoneyAccounts;
use App\Modules\IncomeExpense\Support\IncomeExpenseSettings;
use App\Modules\Reports\Support\ModuleSwitch;
use App\Support\Access\Access;
use App\Support\Access\CurrentBusiness;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\Auth;

/**
 * Opens the buyer's business for one piece of work, whoever's page or job is
 * running, and puts everything back after it. Added by hand (batch 13).
 *
 * "Delivered" is pressed in the seller's panel, but the entry belongs to the
 * buyer. While run() works, all of these are the buyer's: the open business
 * and membership (the business scope, permissions and settings read them),
 * the signed-in person and the request (the audit log would else keep the
 * seller's name and network address in the buyer's log), and the language.
 * The session is never touched.
 */
final class BuyerBooks
{
    /**
     * @template T
     *
     * @param  Closure(Business): T  $do
     * @return T
     *
     * @throws BuyerEntryException when the person is no longer in the business or it is closed
     */
    public static function run(string $businessId, string $userId, Closure $do): mixed
    {
        $user = User::query()->find($userId);
        $membership = $user === null || ! $user->isActive() ? null : Membership::withoutGlobalScope('business')->with(['business', 'role'])
            ->where('business_id', $businessId)->where('user_id', $userId)->where('status', Membership::ACTIVE)->first();
        $locale = app()->getLocale();
        $guard = Auth::guard('web');
        $person = $guard->user();
        $request = app('request');
        $open = [CurrentBusiness::get(), CurrentBusiness::membership()];

        try {
            App::setLocale($user?->locale === 'en' ? 'en' : 'bn');

            if ($membership === null || $membership->business === null) {
                throw new BuyerEntryException('not_member');
            }

            if ($membership->business->status !== 'active') {
                throw new BuyerEntryException('closed', ['business' => $membership->business->name]);
            }

            app()->instance('request', self::blankRequest());
            $guard->setUser($user);
            CurrentBusiness::set($membership->business, $membership);
            Access::flush();

            return $do($membership->business);
        } finally {
            CurrentBusiness::clear();

            if ($open[0] !== null && $open[1] !== null) {
                CurrentBusiness::set($open[0], $open[1]);
            }

            $person === null ? $guard->forgetUser() : $guard->setUser($person);
            app()->instance('request', $request);
            Access::flush();
            App::setLocale($locale);
        }
    }

    /**
     * May the person write this kind here? Only inside run().
     *
     * @throws BuyerEntryException
     */
    public static function mustAllow(Business $business, string $kind): void
    {
        $why = self::blocked($business, $kind);

        if ($why !== null) {
            throw new BuyerEntryException($why, ['business' => $business->name]);
        }
    }

    /** Null when allowed, else the reason. Only inside run(). */
    public static function blocked(Business $business, string $kind): ?string
    {
        // M32.06: a business behind with its fee gets no new entries, from here neither.
        if (Subscriptions::limited($business)) {
            return 'limited';
        }

        if ($kind === BuyerEntry::EXPENSE) {
            return Access::allows('core.ledger.expense.create') ? null : 'no_right';
        }

        return match (true) {
            ! ModuleSwitch::allOn($business, ['core.purchase', 'core.inventory']) => 'module_off',
            ! Access::allows('core.purchase.purchase.create') => 'no_right',
            default => null,
        };
    }

    /** The main cash box, or the first money account there is. */
    public static function cash(Business $business): Account
    {
        $accounts = MoneyAccounts::query($business)->get();

        return $accounts->firstWhere('code', (string) CashbookSettings::get('main_cash')) ?? $accounts->first() ?? throw new BuyerEntryException('no_cash');
    }

    /** The first heading of a settings list that this business has and still uses. */
    public static function heading(Business $business, string $type, string $setting): Account
    {
        $codes = array_map('strval', (array) BuyerEntrySettings::get($setting));
        $have = Account::withoutGlobalScope('business')->where('business_id', $business->getKey())->pickable()->headings($type)
            ->whereNotIn('code', IncomeExpenseSettings::codes('not_offered.'.$type))->get()->keyBy('code');

        foreach ($codes as $code) {
            if ($have->has($code)) {
                return $have->get($code);
            }
        }

        // A business that closed the usual heading still has others: the last one is the most general.
        return $have->sortKeys()->last() ?? throw new BuyerEntryException('no_heading');
    }

    private static function blankRequest(): Request
    {
        $request = Request::create((string) config('app.url'));
        $request->server->remove('REMOTE_ADDR');
        $request->headers->remove('User-Agent');

        return $request;
    }
}
