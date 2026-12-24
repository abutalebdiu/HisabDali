<?php

namespace App\Modules\AirTickets\Support;

use App\Models\JournalLine;
use App\Support\Access\Access;
use App\Support\Access\CurrentBusiness;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * M44.04 What an airline or a consolidator takes for a ticket stands in the
 * books too (2010, 4956, 5990). Whoever reads the books without
 * service.travel.ticket.cost sees that there are such lines, not their sums,
 * and the page says so; the balance of a whole account or party stays, since
 * the books would not add up without it. The same idea as SalaryVeil. Asked
 * by the pages of the ledger, their exports and the list of dues. Added by
 * hand (batch 28).
 */
final class TicketVeil
{
    /** Posting rules of tickets sold, changed and given back. */
    public const RULES = ['air_ticket.v1', 'air_ticket_refund.v1'];

    /** Accounts that tell the buying price. */
    public const ACCOUNTS = [TicketMoney::PAYABLE, TicketMoney::EARNED, TicketMoney::LOSS];

    /** Is somebody reading the open business who may not see what tickets cost? */
    public static function isOn(): bool
    {
        return auth()->check() && CurrentBusiness::id() !== null && ! Access::allows('service.travel.ticket.cost');
    }

    /** Is the sum of this entry, or of its line on this account, kept back? */
    public static function hides(?string $rule, ?string $code = null): bool
    {
        return in_array($rule, self::RULES, true) && ($code === null || in_array($code, self::ACCOUNTS, true)) && self::isOn();
    }

    /** Would a sum of these days on an account of tickets be that of one ticket alone, for a reader who may not see what it cost (batch 30)? $from null = since the start. */
    public static function lone(string $businessId, ?string $from, string $to): bool
    {
        if (! self::isOn()) {
            return false;
        }

        $vouchers = fn (Builder $q) => $q->select('voucher_id')->from('ledger_entries')->where('business_id', $businessId)->whereIn('posting_rule', self::RULES)
            ->when($from !== null, fn (Builder $d) => $d->where('entry_date', '>=', $from))->where('entry_date', '<=', $to);
        $changed = DB::table('air_ticket_events')->where('business_id', $businessId)->whereIn('voucher_id', $vouchers)->select('ticket_id');

        return DB::table('air_tickets')->join('air_ticket_sales', 'air_ticket_sales.id', '=', 'air_tickets.sale_id')->where('air_ticket_sales.business_id', $businessId)->whereIn('air_ticket_sales.voucher_id', $vouchers)
            ->select('air_tickets.id')->union($changed)->limit(2)->get()->count() === 1;
    }

    /** Leaves the lines of tickets out of a sum for that reader (batch 30). @param Builder $query over ledger_entries as e and accounts as a */
    public static function without(Builder $query): Builder
    {
        return self::isOn() ? $query->where(fn (Builder $q) => $q->whereNull('e.posting_rule')->orWhereNotIn('e.posting_rule', self::RULES)->orWhereNotIn('a.code', self::ACCOUNTS)) : $query;
    }

    /** A line of a statement: there, without a sum; only the model in hand changes. */
    public static function line(JournalLine $line, ?string $rule, string $code): JournalLine
    {
        if (self::hides($rule, $code)) {
            $line->setAttribute('debit', 0);
            $line->setAttribute('credit', 0);
            $line->setAttribute('veiled', true);
        }

        return $line;
    }

    /** The lines of an entry that may be shown: not even how many others there are is told. @param Collection<int, JournalLine> $lines @return Collection<int, JournalLine> */
    public static function lines(Collection $lines, ?string $rule): Collection
    {
        return self::hides($rule) ? $lines->reject(fn (JournalLine $l) => in_array((string) $l->account?->code, self::ACCOUNTS, true))->values() : $lines;
    }
}
