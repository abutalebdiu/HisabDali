<?php

namespace App\Modules\ConBills\Support;

use App\Models\Business;
use App\Models\Voucher;
use App\Models\VoucherLine;
use App\Modules\ConProjects\Models\ConProject;
use App\Modules\ConProjects\Support\Projects;
use App\Modules\Ledger\Support\SystemAccounts;
use App\Modules\Vouchers\Support\Vouchers;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * M45.05 The accounts of a contractor's bills and how they are written and
 * read. Every line but money names the operation of the project; 1100, 1170,
 * 1175 and 2190 the client too. Balances are always asked of the ledger.
 * [Which of it is right for tax and VAT is for the accountant to confirm.]
 * Added by hand (batch 28).
 */
final class ConBooks
{
    public const TYPES = ['con_bill', 'con_receipt', 'con_security', 'con_settle'];

    /** What the client owes; kept back from bills; security given; advances not yet taken off; the bills. */
    public const DUE = '1100';

    public const RETENTION = '1170';

    public const SECURITY = '1175';

    public const ADVANCE = '2190';

    public const BILLED = '4961';

    /** Taken off by the client: kept apart until settled, or a cost at once. */
    public const APART = ['vat' => '1180', 'tax' => '1185'];

    public const TAKEN = '5996';

    /** Other things taken off, security that never came back, and what the owner takes for himself. */
    public const OTHER = '5994';

    public const LOST = '5995';

    public const OWNER = '3020';

    /** Accounts whose lines name the client. */
    public const WITH_PARTY = [self::DUE, self::RETENTION, self::SECURITY, self::ADVANCE];

    /**
     * Debit less credit by operation and account code, of everything in the books.
     *
     * @param  list<string>  $operationIds
     * @return array<string, array<string, int>>
     */
    public static function balances(string $businessId, array $operationIds, ?string $asOf = null): array
    {
        if ($operationIds === []) {
            return [];
        }

        $out = [];

        foreach (DB::table('ledger_lines as l')->join('accounts as a', 'a.id', '=', 'l.account_id')->where('l.business_id', $businessId)->whereIn('l.operation_id', $operationIds)->when($asOf, fn ($q) => $q->where('l.entry_date', '<=', $asOf))
            ->whereIn('a.code', [self::DUE, self::RETENTION, self::SECURITY, self::ADVANCE, self::BILLED, ...array_values(self::APART)])
            ->groupBy('l.operation_id', 'a.code')->selectRaw('l.operation_id, a.code, COALESCE(SUM(l.debit), 0) - COALESCE(SUM(l.credit), 0) AS net')->get() as $row) {
            $out[(string) $row->operation_id][(string) $row->code] = (int) $row->net;
        }

        return $out;
    }

    /** What stands on one account for one project, debit less credit. */
    public static function balance(ConProject $project, string $code, ?string $asOf = null): int
    {
        return self::balances((string) $project->business_id, [(string) $project->operation_id], $asOf)[(string) $project->operation_id][$code] ?? 0;
    }

    /**
     * One voucher of a project. The project is locked by whoever calls.
     *
     * @param  list<array<string, mixed>>  $lines
     * @param  array<string, mixed>  $meta
     */
    public static function write(Business $business, string $type, ?ConProject $project, string $day, array $lines, string $userId, ?string $note = null, array $meta = [], ?string $key = null): Voucher
    {
        return Vouchers::create($business, $type, [
            'voucher_date' => $day, 'party_id' => $project === null ? null : (string) $project->party_id, 'operation_id' => $project === null ? null : (string) $project->operation_id, 'client_uuid' => $key,
            'notes' => mb_substr(implode(', ', array_filter([$project?->name, trim((string) $note)])), 0, 200), 'meta' => array_filter(['con_project_id' => $project === null ? null : (string) $project->getKey()]) + $meta,
        ], $lines, $userId);
    }

    /** @return array<string, mixed> */
    public static function line(Business $business, string $code, string $side, int $amount, ?string $words = null, ?string $operationId = null): array
    {
        return ['line_kind' => VoucherLine::ACCOUNT, 'account_id' => (string) SystemAccounts::ensure($business, $code)->getKey(), 'side' => $side, 'amount_paisa' => $amount, 'operation_id' => $operationId, 'description' => blank($words) ? null : mb_substr((string) $words, 0, 190)];
    }

    /** @return array<string, mixed> */
    public static function money(?string $accountId, int $amount): array
    {
        if (blank($accountId)) {
            throw new BillException('account', [], 'account_id');
        }

        return ['line_kind' => VoucherLine::PAYMENT, 'account_id' => $accountId, 'amount_paisa' => $amount];
    }

    /**
     * Under the lock of the project: the row this form made before, or a new one.
     *
     * @template T of \Illuminate\Database\Eloquent\Model
     *
     * @param  class-string<T>  $model  has business_id, project_id and form_key
     * @param  \Closure(ConProject, Business): T  $do
     * @return T
     */
    public static function once(ConProject $project, string $model, string $key, \Closure $do): mixed
    {
        $key = self::key($key);

        return DB::transaction(function () use ($project, $model, $key, $do) {
            $row = Projects::lock($project);
            $before = $model::query()->withoutGlobalScope('business')->where('business_id', $row->business_id)->where('form_key', $key)->first();

            if ($before !== null) {
                return (string) $before->project_id === (string) $row->getKey() ? $before : throw new BillException('form');
            }

            return $do($row, Business::query()->findOrFail($row->business_id));
        });
    }

    public static function key(string $key): string
    {
        return Str::isUuid($key) ? strtolower($key) : throw new BillException('form');
    }
}
