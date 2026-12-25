<?php

namespace App\Modules\MessMoney\Controllers;

use App\Models\Business;
use App\Models\Voucher;
use App\Modules\HomeMoney\Support\HomeMoneyException;
use App\Modules\Ledger\Support\PostingException;
use App\Modules\Mess\Support\Mess;
use App\Modules\Mess\Support\MessException;
use App\Modules\MessMoney\Support\Months;
use App\Modules\Vouchers\Support\VoucherException;
use App\Modules\Vouchers\Support\Vouchers;
use App\Support\Access\CurrentBusiness;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/** M54.03 to M54.06 What the pages of the money of a mess share: the mess, the month of the address, and a refusal in words at its box. Added by hand (batch 33). */
trait MessMoneyPages
{
    private static function business(): Business
    {
        $business = CurrentBusiness::get();
        assert($business instanceof Business);

        return $business;
    }

    /** ?month=2026-11, never one that is still to come; else $else or the running one. */
    private static function month(Request $request, ?string $else = null): string
    {
        $said = $request->query('month', $request->input('month'));

        return is_string($said) && preg_match('/^20\d\d-(0[1-9]|1[0-2])$/', $said) && $said <= Mess::thisMonth() ? $said : ($else ?? Mess::thisMonth());
    }

    /** For mess_money::partials.months. @return array{month: string, label: string, before: string, after: ?string} */
    private static function around(string $month): array
    {
        $first = CarbonImmutable::parse($month.'-01');
        $after = $first->addMonth()->format('Y-m');

        return ['month' => $month, 'label' => Months::label($month), 'before' => $first->subMonth()->format('Y-m'), 'after' => $after <= Mess::thisMonth() ? $after : null];
    }

    /** The voucher of this mess, of one of these types. @param list<string> $types */
    private static function voucher(string $id, array $types): Voucher
    {
        return Voucher::query()->withoutGlobalScope('business')->where('business_id', self::business()->getKey())->whereIn('voucher_type', $types)->with(['lines.account', 'party'])->findOrFail($id);
    }

    private static function dayOf(Voucher $voucher): string
    {
        return substr((string) $voucher->getRawOriginal('voucher_date'), 0, 10);
    }

    /** @param Closure(): mixed $do */
    private function trying(Closure $do): mixed
    {
        try {
            return $do();
        } catch (MessException|HomeMoneyException|VoucherException|PostingException $e) {
            [$words, $at] = match (true) {
                $e instanceof MessException => [$e->getMessage(), $e->field],
                $e instanceof HomeMoneyException => [(string) __('mess_money.errors.photo'), 'photo'],
                default => [(string) Vouchers::message($e), 'form'],
            };

            return back()->withInput()->withErrors([$at => $words])->with('error', $words);
        }
    }

    private static function done(string $route, array $with, string $words, array $values = []): RedirectResponse
    {
        return redirect()->route($route, $with)->with('success', __('mess_money.done.'.$words, $values));
    }
}
