<?php

namespace App\Modules\Hatchery\Controllers;

use App\Models\Account;
use App\Models\Business;
use App\Modules\Cashbook\Support\MoneyAccounts;
use App\Modules\Hatchery\Support\HatchException;
use App\Modules\Hatchery\Support\HatchSettings;
use App\Modules\LivestockBooks\Requests\TradeRequest;
use App\Modules\LivestockBooks\Support\LivestockBooksException;
use App\Modules\Parties\Models\Party;
use App\Modules\Reports\Support\ReportPeriod;
use App\Modules\Vouchers\Support\Vouchers;
use App\Support\Access\Access;
use App\Support\Access\CurrentBusiness;
use App\Support\Display;
use Closure;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/** M85.05 What the pages of the hatchery have in common: a refusal goes back to the form at its field, who sees money, the lists of a form. Added by hand (batch 47). */
trait HatchPages
{
    /** @param Closure(): RedirectResponse $do */
    private function doing(Closure $do, string $bag = 'default'): RedirectResponse
    {
        try {
            return $do();
        } catch (HatchException|LivestockBooksException $e) {
            return back()->withInput()->withErrors([$e->field => $e->userMessage()], $bag)->with('error', $e->userMessage());
        } catch (\Throwable $e) {
            return back()->withInput()->with('error', Vouchers::message($e) ?? throw $e);
        }
    }

    private function business(): Business
    {
        return CurrentBusiness::get();
    }

    /** Cost and income of a round are for who may see profit. */
    private function money(): bool
    {
        return Access::allows('agri.livestock.profit.view');
    }

    /** Buying for the hatchery and selling brood fish touch the cash box. */
    private function buys(): bool
    {
        return Access::allows('agri.livestock.money.create');
    }

    private function period(Request $request, string $start = 'this_month'): ReportPeriod
    {
        return ReportPeriod::fromRequest($request, $start);
    }

    /** @return array<string, mixed> money accounts, people, today */
    private function pays(): array
    {
        $pays = MoneyAccounts::options();

        return [
            'payments' => $pays, 'payment' => Account::query()->pickable()->where('code', '1010')->value('id') ?? array_key_first($pays), 'today' => HatchSettings::today(), 'mayParty' => Access::allows(TradeRequest::PARTY_KEY),
            'parties' => Party::query()->pickable()->orderBy('name')->limit(500)->get(['id', 'name', 'mobile'])->mapWithKeys(fn (Party $p) => [(string) $p->getKey() => $p->name.($p->mobile ? ' · '.Display::digits((string) $p->mobileLast4()) : '')])->all(),
        ];
    }
}
