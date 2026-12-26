<?php

namespace App\Modules\DairyCows\Controllers;

use App\Models\Account;
use App\Modules\CarePlans\Support\CareException;
use App\Modules\Cashbook\Support\MoneyAccounts;
use App\Modules\DairyBreeding\Support\BreedingException;
use App\Modules\DairyCows\Support\DairyException;
use App\Modules\Livestock\Support\LivestockException;
use App\Modules\LivestockBooks\Support\LivestockBooksException;
use App\Modules\Parties\Models\Party;
use App\Modules\Vouchers\Support\Vouchers;
use App\Support\Display;
use Closure;
use Illuminate\Http\RedirectResponse;

/** M58 A refusal goes back to the form, at the field it is about, with the words of its module. Added by hand (batch 35). */
trait RefusesDairy
{
    /** Fields of the engine and of buying that have another name here. */
    private const FIELDS = ['amount' => 'price', 'lines' => 'price', 'account' => 'payment_account_id', 'asset_id' => 'name', 'kind_id' => 'form', 'heads' => 'form', 'plan' => 'plan_id', 'on' => 'born_on', 'calves' => 'form'];

    private function doing(Closure $do): RedirectResponse
    {
        $keep = request()->except(['photo', 'photos']);

        try {
            return $do();
        } catch (DairyException|LivestockException|LivestockBooksException|BreedingException|CareException $e) {
            $field = str_starts_with($e->field, 'lines.') ? (str_ends_with($e->field, '.amount') ? 'price' : 'form') : (self::FIELDS[$e->field] ?? $e->field);

            return back()->withInput($keep)->withErrors([$field => $e->userMessage()])->with('error', $e->userMessage());
        } catch (\Throwable $e) {
            $message = Vouchers::message($e);

            if ($message === null) {
                throw $e;
            }

            return back()->withInput($keep)->with('error', $message);
        }
    }

    /** @return array<string, string> */
    private function parties(): array
    {
        return Party::query()->pickable()->orderBy('name')->limit(500)->get(['id', 'name', 'mobile'])
            ->mapWithKeys(fn (Party $p) => [(string) $p->getKey() => $p->name.($p->mobile ? ' · '.Display::digits((string) $p->mobileLast4()) : '')])->all();
    }

    /** Money accounts and the one that stands first. @return array{payments: array<string, string>, payment: ?string} */
    private function payments(): array
    {
        $pays = MoneyAccounts::options();

        return ['payments' => $pays, 'payment' => Account::query()->pickable()->where('code', '1010')->value('id') ?? array_key_first($pays)];
    }
}
