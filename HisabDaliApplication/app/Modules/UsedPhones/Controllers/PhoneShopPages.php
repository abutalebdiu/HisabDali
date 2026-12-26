<?php

namespace App\Modules\UsedPhones\Controllers;

use App\Models\Business;
use App\Modules\Parties\Models\Party;
use App\Modules\PhoneGoods\Support\PhoneGoodException;
use App\Modules\Sales\Support\SalesException;
use App\Modules\SalonPackages\Support\Buyers;
use App\Modules\SetOffs\Support\SetOffException;
use App\Modules\UsedPhones\Support\PhoneShopException;
use App\Modules\Vouchers\Support\VoucherException;
use App\Modules\Vouchers\Support\Vouchers;
use App\Support\Access\CurrentBusiness;
use Closure;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Str;

/** Does it, or goes back to the form with the words of what was refused; what is secret never lies in the session. For used phones and selling by instalments. Added by hand (batch 38). */
trait PhoneShopPages
{
    /** @param Closure(): RedirectResponse $do */
    protected function doing(Closure $do): RedirectResponse
    {
        try {
            return $do();
        } catch (PhoneShopException|SalesException|SetOffException|PhoneGoodException $e) {
            [$field, $words] = [$e->field ?? 'form', $e->userMessage()];
        } catch (\Throwable $e) {
            $words = Vouchers::message($e);

            if ($words === null) {
                throw $e;
            }

            $field = $e instanceof VoucherException ? ($e->field() ?? 'form') : 'form';
        }

        // The boxes of these pages.
        $field = ['numbers' => 'number', 'payments' => request()->has('down') ? 'down' : 'paid'][$field] ?? $field;

        return back()->withInput(request()->except(['nid', 'photo']))->withErrors([$field => $words])->with('error', $words);
    }

    protected static function business(): Business
    {
        return CurrentBusiness::get();
    }

    /** One key for one form, also after it came back. */
    protected static function key(): string
    {
        return is_string(old('form_key')) ? old('form_key') : (string) Str::uuid();
    }

    /** People to choose from, with the last three digits only. @return array<string, string> */
    protected static function people(string $field = 'party_id'): array
    {
        $keep = old($field);

        return Party::query()->pickable(is_string($keep) && Str::isUuid($keep) ? $keep : null)->orderBy('name')->get(['id', 'name', 'mobile'])->mapWithKeys(fn (Party $p) => [(string) $p->getKey() => Buyers::shown($p)])->all();
    }
}
