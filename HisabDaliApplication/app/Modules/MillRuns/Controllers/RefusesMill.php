<?php

namespace App\Modules\MillRuns\Controllers;

use App\Models\Account;
use App\Modules\Cashbook\Support\MoneyAccounts;
use App\Modules\MillRuns\Support\MillException;
use App\Modules\Reports\Support\ReportPeriod;
use App\Modules\Vouchers\Support\Vouchers;
use App\Support\Access\Access;
use Closure;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/** M61.01 What the pages of a mill have in common: a refusal goes back to the form at its field, the days of a list, who sees prices. Added by hand (batch 37). */
trait RefusesMill
{
    private function doing(Closure $do): RedirectResponse
    {
        try {
            return $do();
        } catch (MillException $e) {
            return back()->withInput()->withErrors([$e->field => $e->userMessage()])->with('error', $e->userMessage());
        } catch (\Throwable $e) {
            return back()->withInput()->with('error', Vouchers::message($e) ?? throw $e);
        }
    }

    /** What paddy cost is for who may see purchases. */
    private function money(): bool
    {
        return Access::allows('core.purchase.purchase.view');
    }

    private function period(Request $request, string $start = 'this_month'): ReportPeriod
    {
        return ReportPeriod::fromRequest($request, $start);
    }

    /** Money accounts and the one that stands first. @return array{payments: array<string, string>, payment: ?string} */
    private function payments(): array
    {
        $pays = MoneyAccounts::options();

        return ['payments' => $pays, 'payment' => Account::query()->pickable()->where('code', '1010')->value('id') ?? array_key_first($pays)];
    }
}
