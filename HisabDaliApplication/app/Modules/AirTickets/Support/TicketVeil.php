<?php

namespace App\Modules\AirTickets\Support;

use App\Models\JournalLine;
use App\Support\Access\Access;
use App\Support\Access\CurrentBusiness;
use Illuminate\Support\Collection;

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
