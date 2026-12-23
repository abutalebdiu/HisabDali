<?php

namespace App\Modules\FreeInvoices\Support;

use App\Models\Business;
use App\Models\Voucher;
use App\Models\VoucherLine;
use App\Modules\FreeMoney\Support\Wallets;
use App\Modules\FreeProjects\Support\FreeException;
use App\Modules\FreeProjects\Support\Fx;
use App\Modules\Ledger\Support\SystemAccounts;
use App\Modules\Vouchers\Support\Vouchers;
use Closure;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * M47.02 The accounts of a freelancer's invoices and how they are written.
 * Everything about one client's invoices and money happens under one lock,
 * client(): first the client, then a wallet, then the voucher. [Which of it
 * is right for tax is for the accountant to confirm.] Added by hand (batch 29).
 */
final class ClientBooks
{
    public const TYPES = ['free_invoice', 'free_receipt'];

    /** What clients owe, and what they paid ahead: both name the client. */
    public const DUE = '1100';

    public const ADVANCE = '2190';

    public const INCOME = '4962';

    public const WALLETS = '1190';

    /** Tax a bank took. */
    public const TAX = '1185';

    /** Kept by the marketplace; cost of sending the money. */
    public const FEE = '5998';

    public const TRANSFER = '5999';

    /** The rate of the day against the rate of the books. */
    public const GAINED = '4963';

    public const LOST = '5997';

    public const WITH_PARTY = [self::DUE, self::ADVANCE];

    /** Inside a transaction: nobody else writes invoices or money of this client until the end of it. */
    public static function client(string $businessId, string $partyId): void
    {
        DB::select('select pg_advisory_xact_lock(hashtext(?))', ['free.client:'.$businessId.':'.$partyId]);
    }

    /**
     * The row this form made before, or a new one. The client is locked.
     *
     * @template T of Model
     *
     * @param  class-string<T>  $model  has business_id, party_id and form_key
     * @param  Closure(string): T  $do  gets the clean key
     * @return T
     */
    public static function once(string $businessId, string $partyId, string $model, ?string $key, Closure $do): mixed
    {
        $key = self::key($key);

        return DB::transaction(function () use ($businessId, $partyId, $model, $key, $do) {
            self::client($businessId, $partyId);
            $before = $model::query()->withoutGlobalScope('business')->where('business_id', $businessId)->where('form_key', $key)->first();

            if ($before !== null) {
                return (string) $before->party_id === $partyId ? $before : throw self::no('form');
            }

            return $do($key);
        });
    }

    public static function key(?string $key): string
    {
        return $key === null ? (string) Str::uuid() : (Str::isUuid($key) ? strtolower($key) : throw self::no('form'));
    }

    /**
     * @param  list<array<string, mixed>|null>  $lines  of line() and money(); empty ones are left out
     * @param  array<string, mixed>  $meta
     */
    public static function write(Business $business, string $type, string $partyId, ?string $projectId, string $day, array $lines, string $userId, ?string $note, array $meta, string $key): Voucher
    {
        return Vouchers::create($business, $type, ['voucher_date' => $day, 'party_id' => $partyId, 'operation_id' => $projectId, 'client_uuid' => $key, 'notes' => blank($note) ? null : mb_substr((string) $note, 0, 200), 'meta' => $meta], array_values(array_filter($lines)), $userId);
    }

    /** One side of one system account, or null for nothing. @return array<string, mixed>|null */
    public static function line(Business $business, string $code, string $side, int $paisa, ?string $projectId = null, ?string $words = null): ?array
    {
        return $paisa === 0 ? null : self::money((string) SystemAccounts::ensure($business, $code)->getKey(), $side, $paisa) + ['operation_id' => $projectId, 'description' => blank($words) ? null : mb_substr((string) $words, 0, 190)];
    }

    /** @return array<string, mixed> */
    public static function money(?string $accountId, string $side, int $paisa): array
    {
        return blank($accountId) ? throw self::no('account', [], 'account_id') : ['line_kind' => VoucherLine::ACCOUNT, 'account_id' => $accountId, 'side' => $side, 'amount_paisa' => $paisa];
    }

    /**
     * Debit less credit by project (operation) and account, of everything in the books.
     *
     * @param  list<string>  $projectIds
     * @return array<string, array<string, int>>
     */
    public static function balances(string $businessId, array $projectIds): array
    {
        if ($projectIds === []) {
            return [];
        }

        $out = [];

        foreach (DB::table('ledger_lines as l')->join('accounts as a', 'a.id', '=', 'l.account_id')->where('l.business_id', $businessId)->whereIn('l.operation_id', $projectIds)->whereIn('a.code', [self::DUE, self::ADVANCE, self::INCOME])
            ->groupBy('l.operation_id', 'a.code')->selectRaw('l.operation_id, a.code, COALESCE(SUM(l.debit), 0) - COALESCE(SUM(l.credit), 0) AS net')->get() as $row) {
            $out[(string) $row->operation_id][(string) $row->code] = (int) $row->net;
        }

        return $out;
    }

    /** What part of a booked sum goes with a part of the foreign money; the last part takes all the rest. */
    public static function share(int $paisa, int $part, int $whole): int
    {
        return $part === $whole ? $paisa : Wallets::share($paisa, $part, $whole);
    }

    /** The rate as it is kept: 1 for taka; for other money typed, and never under one taka. @throws FreeException */
    public static function rate(string $currency, ?string $rate, string $field = 'rate'): string
    {
        if ($currency === Fx::TAKA) {
            return '1';
        }

        blank($rate) && throw self::no('rate', ['currency' => $currency], $field);
        bccomp((string) $rate, '1', 4) < 0 && throw self::no('rate_low', ['currency' => $currency], $field);

        return Fx::clean((string) $rate);
    }

    /** @param array<string, mixed> $values */
    public static function no(string $reason, array $values = [], string $field = 'form'): FreeException
    {
        return new FreeException($reason, $values, $field, 'free_invoices');
    }
}
