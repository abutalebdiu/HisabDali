<?php

namespace App\Modules\Funds\Support;

use App\Models\Business;
use App\Models\Voucher;
use App\Models\VoucherLine;
use App\Modules\Funds\Models\Fund;
use App\Modules\Ledger\Support\Money;
use App\Modules\Ledger\Support\SystemAccounts;
use App\Modules\Vouchers\Support\VoucherException;
use App\Modules\Vouchers\Support\Vouchers;
use Illuminate\Support\Facades\DB;

/**
 * M48.05 Money moved from one fund to another, as a voucher (fund_move, MV).
 * null = the general fund. Nothing leaves a closed fund, and never more than
 * a fund holds; no cash account moves. The same way says at the start which
 * of the money in hand is zakat money: from the general fund to it. Taken
 * back like any voucher (FundKeeper looks after what the other fund holds
 * then). Added by hand (batch 30).
 */
final class FundMoves
{
    /** Both sides of a move stand here. */
    public const ACCOUNT = '3050';

    /**
     * @param  string|null  $key  the form's uuid: the same form sent twice gives the first voucher back
     *
     * @throws VoucherException fund, fund_same, fund_closed, fund_short
     */
    public static function move(Business $business, ?string $from, ?string $to, int $paisa, string $day, string $why, string $userId, ?string $key = null): Voucher
    {
        return DB::transaction(function () use ($business, $from, $to, $paisa, $day, $why, $userId, $key) {
            $account = SystemAccounts::ensure($business, self::ACCOUNT);
            $funds = Fund::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->orderBy('id')->lock(Funds::LOCK)->get()->keyBy(fn (Fund $f) => (string) $f->getKey());

            // The same form sent again: before any check, which the first one may have changed.
            if ($key !== null && ($old = Voucher::withoutGlobalScope('business')->where('business_id', $business->getKey())->where('client_uuid', strtolower($key))->first()) !== null) {
                return $old;
            }

            foreach (['from_fund' => $from, 'to_fund' => $to] as $field => $id) {
                if (! Funds::on($business) || ($id !== null && ! ($funds->get($id)?->active))) {
                    throw new VoucherException('fund', Funds::say('errors.fund'), ['field' => $field]);
                }
            }

            if ($from === $to) {
                throw new VoucherException('fund_same', Funds::say('errors.same'), ['field' => 'to_fund']);
            }

            if ($from !== null && $funds[$from]->closed) {
                throw new VoucherException('fund_closed', Funds::say('errors.closed', ['fund' => $funds[$from]->name]), ['field' => 'from_fund']);
            }

            $has = Funds::money((string) $business->getKey(), $from);

            if ($paisa > $has) {
                throw new VoucherException('fund_short', Funds::say('errors.short', ['fund' => Funds::name($from), 'sum' => Money::show($paisa - $has)]), ['field' => 'amount']);
            }

            $line = fn (string $side, ?string $fund, string $words) => ['line_kind' => VoucherLine::ACCOUNT, 'account_id' => $account->getKey(), 'side' => $side, 'amount_paisa' => $paisa, 'description' => mb_substr($words, 0, 200), 'meta' => ['fund_id' => $fund]];

            return Vouchers::create($business, 'fund_move', ['voucher_date' => $day, 'notes' => $why, 'fund_id' => null, 'meta' => ['from_fund' => $from, 'to_fund' => $to], 'client_uuid' => $key], [
                $line('debit', $from, Funds::say('move.left', ['fund' => Funds::name($from)], 'bn')),
                $line('credit', $to, Funds::say('move.came', ['fund' => Funds::name($to)], 'bn')),
            ], $userId);
        });
    }
}
