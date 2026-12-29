<?php

namespace App\Modules\WorkWages\Controllers;

use App\Models\Business;
use App\Modules\Hr\Support\HrException;
use App\Modules\Ledger\Support\PostingException;
use App\Modules\Vouchers\Support\VoucherAccess;
use App\Modules\Vouchers\Support\VoucherException;
use App\Modules\Vouchers\Support\Vouchers;
use App\Modules\WorkWages\Support\People;
use App\Modules\WorkWages\Support\Trades;
use App\Modules\WorkWages\Support\WageException;
use App\Support\Access\Access;
use App\Support\Access\CurrentBusiness;
use Closure;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\View\View;

/** What the pages of WorkWages share. The trade comes from the route (its defaults), never from the request. Added by hand (batch 42). */
trait WagePages
{
    private static function business(): Business
    {
        $business = CurrentBusiness::get();
        assert($business instanceof Business);

        return $business;
    }

    private static function trade(): string
    {
        $trade = (string) (request()->route()?->defaults['trade'] ?? '');
        Trades::get($trade);

        return $trade;
    }

    /** panel.factory_wages.<name> */
    private static function to(string $name, mixed $parameters = []): string
    {
        return route(Trades::get(self::trade())['route'].$name, $parameters);
    }

    /** A page with what every one of them needs: $trade, $base (start of the route names), $manage, $money, $hrOn. @param array<string, mixed> $data */
    private static function page(string $view, array $data = []): View
    {
        $t = Trades::get(self::trade());

        return view('work_wages::'.$view, $data + ['trade' => self::trade(), 'base' => $t['route'], 'manage' => self::mayManage(), 'money' => self::seesMoney(), 'hrOn' => People::hrOn(self::business())]);
    }

    /** Does it, or goes back to the form with the words of a refusal. @param Closure(): RedirectResponse $do */
    private function doing(Closure $do, ?string $back = null): RedirectResponse
    {
        try {
            return $do();
        } catch (WageException|PostingException|VoucherException|HrException $e) {
            [$field, $words] = $e instanceof WageException || $e instanceof HrException ? [$e->field, $e->userMessage()] : [$e instanceof VoucherException && $e->field() === 'reason' ? 'reason' : 'form', (string) Vouchers::message($e)];

            return ($back === null ? back() : redirect()->to($back))->withInput()->withErrors([$field => $words]);
        }
    }

    private static function mayManage(): bool
    {
        return Access::allows(Trades::get(self::trade())['area'].'.wage.manage');
    }

    /** Rates and sums are only for who may see the wages of this trade. */
    private static function seesMoney(): bool
    {
        return Access::allows(Trades::get(self::trade())['area'].'.wage.view');
    }

    private static function mayRecord(): bool
    {
        return self::mayManage() || Access::allows(Trades::get(self::trade())['record']);
    }

    /** May something be taken back here, and does the business not keep that for its owner? */
    private static function mayUndo(): bool
    {
        return self::mayManage() && (VoucherAccess::isOwner() || ! VoucherAccess::ownerOnlyReverse());
    }

    /** A row of this business (and of this trade, where it has one), or 404. */
    private static function own(Model $row): void
    {
        abort_unless((string) $row->business_id === (string) self::business()->getKey() && ($row->getAttribute('trade') ?? self::trade()) === self::trade(), 404);
    }

    /** An id in the address, or null. */
    private static function asked(Request $request, string $key): ?string
    {
        return is_string($request->query($key)) && Str::isUuid($request->query($key)) ? strtolower((string) $request->query($key)) : null;
    }
}
