<?php

namespace App\Modules\EventCosts\Controllers;

use App\Models\Business;
use App\Modules\Cashbook\Support\MoneyAccounts;
use App\Modules\EventBookings\Models\EventBooking;
use App\Modules\EventCosts\Support\EventCostException;
use App\Modules\Labour\Support\WageBook as LabourBook;
use App\Modules\Sales\Support\SalesForms;
use App\Support\Access\CurrentBusiness;
use Closure;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Str;

/** What the pages of M68.04 share. Added by hand (batch 40). */
trait CostPages
{
    private static function business(): Business
    {
        $business = CurrentBusiness::get();
        assert($business instanceof Business);

        return $business;
    }

    /** An event of this business, or 404. */
    private static function bookingOf(mixed $id): EventBooking
    {
        return (is_string($id) && Str::isUuid($id) ? EventBooking::query()->with(['operation', 'party', 'hall', 'shift'])->find($id) : null) ?? abort(404);
    }

    /** Does it, or goes back to the form with the words of a refusal. @param Closure(): RedirectResponse $do */
    private function doing(Closure $do): RedirectResponse
    {
        try {
            return $do();
        } catch (EventCostException $e) {
            return back()->withInput()->withErrors([$e->field => $e->userMessage()]);
        } catch (\Throwable $e) {
            return SalesForms::refused($e);
        }
    }

    /** Where money can be taken from, and what is chosen at the start. @return array{accounts: array<string, string>, account: ?string} */
    private static function money(): array
    {
        $accounts = MoneyAccounts::options();

        return ['accounts' => $accounts, 'account' => LabourBook::defaultPaymentAccount($accounts)];
    }
}
