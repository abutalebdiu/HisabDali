<?php

namespace App\Modules\FishSales\Controllers;

use App\Models\Account;
use App\Modules\Cashbook\Support\MoneyAccounts;
use App\Modules\FishSales\Support\FishSaleException;
use App\Modules\Livestock\Support\LivestockException;
use App\Modules\LivestockBooks\Support\LivestockBooksException;
use App\Modules\Vouchers\Support\Vouchers;
use Closure;
use Illuminate\Http\RedirectResponse;

/** M85.04 A refusal goes back to the form, at the field it is about. Added by hand (batch 47). */
trait RefusesFishSale
{
    private function doing(Closure $do): RedirectResponse
    {
        try {
            return $do();
        } catch (FishSaleException|LivestockException|LivestockBooksException $e) {
            return back()->withInput()->withErrors([$e->field => $e->userMessage()])->with('error', $e->userMessage());
        } catch (\Throwable $e) {
            $message = Vouchers::message($e) ?? throw $e;

            return back()->withInput()->with('error', $message);
        }
    }

    /** Where money came or went: the choices, and cash. @return array{0: array<string, string>, 1: ?string} */
    private function pays(): array
    {
        $pays = MoneyAccounts::options();

        return [$pays, Account::query()->pickable()->where('code', '1010')->value('id') ?? array_key_first($pays)];
    }
}
