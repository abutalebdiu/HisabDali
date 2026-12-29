<?php

namespace App\Modules\HotelAgents\Support;

use App\Models\Business;
use App\Models\Voucher;
use App\Models\VoucherLine;
use App\Modules\HotelAgents\Models\HotelAgent;
use App\Modules\HotelAgents\Models\HotelAgentStay;
use App\Modules\HotelBills\Support\StayMoney;
use App\Modules\HotelStays\Models\HotelStay;
use App\Modules\IncomeExpense\Support\CategoryVouchers;
use App\Modules\Ledger\Support\SystemAccounts;
use App\Modules\Vouchers\Support\Vouchers;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/**
 * M69.05 The commission of an agent for a stay: an ordinary expense owed to
 * it (Dr 5954, Cr 2010, operation = the stay), written when the rooms are
 * billed and set right each time a bill of the stay is written, lowered or
 * taken back (AgentWatcher). sync() compares what stands with what it should
 * be: too much is taken back, the last paper first; what is missing is
 * written. So a bill of rooms in parts gives a paper for each part, and
 * calling it twice does nothing the second time.
 *
 * The percent is of what the rooms were sold for, less discount and returns,
 * without VAT. Whoever calls holds the stay (Stays::lock). Added by hand
 * (batch 41).
 */
final class Commissions
{
    public const ACCOUNT = '5954';

    /** True while sync() itself takes a paper back. */
    private static bool $own = false;

    /** Papers of commission of this stay that stand, the oldest first. @return Builder<Voucher> */
    public static function standing(HotelAgentStay $row): Builder
    {
        return Voucher::query()->withoutGlobalScope('business')->where('business_id', $row->business_id)->where('voucher_type', 'expense')->where('status', Voucher::POSTED)->where('operation_id', $row->stay_id)
            ->whereRaw("meta->>'hotel_agent_stay' = ?", [(string) $row->getKey()])->orderBy('created_at')->orderBy('id');
    }

    /** What rooms and the rest of a stay were sold for by now, less discount and returns, without VAT. @return array{rooms: int, rest: int} */
    public static function sold(HotelStay $stay): array
    {
        $out = ['rooms' => 0, 'rest' => 0];
        $sales = StayMoney::salesOf([(string) $stay->getKey()])->get(['id', 'total_paisa', 'meta']);
        $kind = $sales->mapWithKeys(fn (Voucher $v) => [(string) $v->getKey() => $v->metaValue('hotel_kind') === StayMoney::ROOMS ? 'rooms' : 'rest'])->all();

        foreach ($sales as $sale) {
            $out[$kind[(string) $sale->getKey()]] += (int) $sale->total_paisa - (int) $sale->metaValue('vat_total_paisa', 0);
        }

        $back = $kind === [] ? collect() : Voucher::query()->withoutGlobalScope('business')->where('voucher_type', 'sale_return')->where('status', Voucher::POSTED)->whereIn('ref_voucher_id', array_keys($kind))->get(['id', 'ref_voucher_id', 'total_paisa']);
        $vat = $back->isEmpty() ? [] : VoucherLine::query()->withoutGlobalScope('business')->whereIn('voucher_id', $back->modelKeys())->groupBy('voucher_id')->selectRaw("voucher_id, coalesce(sum((meta->'vat'->>'vat_paisa')::bigint), 0) as vat")->pluck('vat', 'voucher_id');

        foreach ($back as $one) {
            $out[$kind[(string) $one->ref_voucher_id]] -= (int) $one->total_paisa - (int) ($vat[(string) $one->getKey()] ?? 0);
        }

        return $out;
    }

    /** What the commission of this stay is now: nothing before the rooms are billed, nothing for one that was called off unless somebody typed it for that. */
    public static function due(HotelStay $stay, HotelAgentStay $row): int
    {
        if ($stay->isOff()) {
            return $row->typed_off ? (int) $row->typed_paisa : 0;
        }

        $sold = self::sold($stay);

        return match (true) {
            $sold['rooms'] <= 0 => 0,
            $row->typed_paisa !== null && ! $row->typed_off => $row->typed_paisa,
            $row->net_paisa !== null => max(0, $sold['rooms'] - $row->net_paisa),
            $row->permyriad === null => 0,
            default => intdiv(($sold['rooms'] + ($row->base === HotelAgent::ALL ? max(0, $sold['rest']) : 0)) * $row->permyriad + 5000, 10000),
        };
    }

    /** Set right what stands. Inside a transaction that holds the stay. $anew: another agreement, so one new paper takes the place of all. */
    public static function sync(HotelStay $stay, ?string $userId, ?string $day = null, bool $anew = false): void
    {
        $row = HotelAgentStay::query()->withoutGlobalScope('business')->with('agent')->where('stay_id', $stay->getKey())->lockForUpdate()->first();

        if ($row === null) {
            return;
        }

        $due = self::due($stay, $row);
        $papers = self::standing($row)->get()->all();
        $sum = array_sum(array_map(fn (Voucher $v) => (int) $v->total_paisa, $papers));

        while (($sum > $due || ($anew && $sum !== $due)) && $papers !== []) {
            $last = array_pop($papers);
            $sum -= (int) $last->total_paisa;
            $was = self::$own;
            self::$own = true;

            try {
                Vouchers::reverse($last, (string) __('hotel_agents.papers.changed', [], 'bn'), $userId);
            } finally {
                self::$own = $was;
            }
        }

        if ($sum < $due) {
            self::write($stay, $row, $due - $sum, $day ?? HotelStay::today(), $userId);
        }
    }

    /** Somebody took a paper of commission back on a common page: that is what he wants, so it is not written again by the next bill. */
    public static function takenBack(Voucher $voucher): void
    {
        if (self::$own || $voucher->metaValue('hotel_agent_stay') === null) {
            return;
        }

        $row = HotelAgentStay::query()->withoutGlobalScope('business')->with('stay')->whereKey($voucher->metaValue('hotel_agent_stay'))->lockForUpdate()->first();
        $row?->forceFill(['typed_paisa' => (int) self::standing($row)->sum('total_paisa'), 'typed_word' => (string) __('hotel_agents.papers.taken_back', [], 'bn'), 'typed_off' => (bool) $row->stay?->isOff()])->save();
    }

    private static function write(HotelStay $stay, HotelAgentStay $row, int $paisa, string $day, ?string $userId): void
    {
        $business = Business::query()->findOrFail($stay->business_id);
        $code = (string) DB::table('operations')->where('id', $stay->operation_id)->value('code');
        $words = (string) __($row->typed_paisa === null && $row->net_paisa === null && $row->permyriad !== null ? 'hotel_agents.papers.commission' : 'hotel_agents.papers.commission_typed', ['code' => $code, 'n' => strtr(HotelAgent::percent($row->permyriad), array_combine(range(0, 9), preg_split('//u', '০১২৩৪৫৬৭৮৯', -1, PREG_SPLIT_NO_EMPTY)))], 'bn');
        CategoryVouchers::record($business, 'expense', ['voucher_date' => $day, 'party_id' => (string) $row->agent->party_id, 'operation_id' => (string) $stay->operation_id, 'notes' => $words, 'hotel_agent_stay' => (string) $row->getKey(),
            'lines' => [['account_id' => (string) SystemAccounts::ensure($business, self::ACCOUNT)->getKey(), 'amount_paisa' => $paisa, 'description' => $words]]], $userId, 'system');
    }
}
