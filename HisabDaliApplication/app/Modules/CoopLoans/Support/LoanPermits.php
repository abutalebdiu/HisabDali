<?php

namespace App\Modules\CoopLoans\Support;

use App\Models\Business;
use App\Models\User;
use App\Modules\CoopLoans\Models\CoopLoanPermit;
use App\Modules\CoopMembers\Support\CoopException;
use App\Modules\CoopMembers\Support\CoopSettings;
use App\Modules\Reports\Support\ReportAccess;
use App\Support\Audit\Audit;
use Illuminate\Support\Facades\DB;

/**
 * M49.03 The only writer of coop_loan_permits, for a platform admin with
 * admin.coop_loan.update (asked here again, not only on the route). Nothing
 * is opened without who gave the paper, its number, its day, who checked it
 * and what it says. A new paper takes the place of the one before. Every step
 * is in the change log. Added by hand (batch 30).
 */
final class LoanPermits
{
    private const KEY = 'admin.coop_loan.update';

    /**
     * Open the platform ($business null, kind opinion) or one association.
     *
     * @param  array{kind?: string, given_by?: ?string, number?: ?string, issued_on?: ?string, valid_until?: ?string, no_end?: bool, checked_by?: ?string, words?: ?string}  $data
     *
     * @throws CoopException
     */
    public static function open(?Business $business, array $data, User $admin): CoopLoanPermit
    {
        self::may($admin);
        $today = CoopSettings::today();
        $kind = $business === null ? CoopLoanPermit::OPINION : (string) ($data['kind'] ?? '');
        $text = fn (string $k) => trim((string) ($data[$k] ?? ''));

        if ($business !== null && ! in_array($kind, CoopLoanPermit::KINDS, true)) {
            throw self::no('kind', [], 'kind');
        }

        foreach (['given_by', 'number', 'issued_on', 'checked_by', 'words'] as $box) {
            $text($box) !== '' || throw self::no('needed', ['field' => (string) __('coop_loan_permits.fields.'.$box)], $box);
        }

        $text('issued_on') <= $today || throw self::no('future', [], 'issued_on');
        $until = $text('valid_until') ?: null;

        if ($until === null && empty($data['no_end'])) {
            throw self::no('until', [], 'valid_until');
        }

        if ($until !== null && ($until < $today || $until < $text('issued_on'))) {
            throw self::no('over', [], 'valid_until');
        }

        if ($business !== null && ! in_array('M49', $business->enabledModules(), true)) {
            throw self::no('not_association', [], 'permit');
        }

        return DB::transaction(function () use ($business, $kind, $text, $until, $admin) {
            self::lock();
            $old = CoopLoanPermit::query()->notShut()->where('business_id', $business?->getKey())->lockForUpdate()->first();
            $old?->forceFill(['shut_at' => now(), 'shut_by' => $admin->getKey(), 'shut_reason' => (string) __('coop_loan_permits.replaced', [], 'bn')])->save();
            $row = (new CoopLoanPermit)->forceFill([
                'business_id' => $business?->getKey(), 'kind' => $kind, 'given_by' => $text('given_by'), 'number' => $text('number'), 'issued_on' => $text('issued_on'),
                'valid_until' => $until, 'checked_by' => $text('checked_by'), 'words' => $text('words'), 'opened_by' => $admin->getKey(),
            ]);
            $row->save();
            self::log('opened', $row, $admin, ['kind' => $kind, 'number' => $row->number, 'issued_on' => $text('issued_on'), 'valid_until' => $until]);

            return $row;
        });
    }

    /** Shut at once; loans that exist can still be paid back. @throws CoopException */
    public static function shut(CoopLoanPermit $permit, string $reason, User $admin): CoopLoanPermit
    {
        self::may($admin);
        $reason = trim($reason);
        mb_strlen($reason) >= 5 || throw self::no('reason', [], 'reason');

        return DB::transaction(function () use ($permit, $reason, $admin) {
            self::lock();
            $row = CoopLoanPermit::query()->whereKey($permit->getKey())->lockForUpdate()->firstOrFail();

            // Two admins at the same moment: the first reason stays.
            if ($row->shut_at !== null) {
                return $row;
            }

            $row->forceFill(['shut_at' => now(), 'shut_by' => $admin->getKey(), 'shut_reason' => $reason])->save();
            self::log('shut', $row, $admin, ['reason' => $reason]);

            return $row;
        });
    }

    /** The paper that counts for the platform (null) or an association, also when its last day is over. */
    public static function current(?string $businessId): ?CoopLoanPermit
    {
        return CoopLoanPermit::query()->notShut()->where('business_id', $businessId)->first();
    }

    private static function may(User $admin): void
    {
        ReportAccess::adminHolds($admin, self::KEY) || throw self::no('not_you', [], 'permit');
    }

    /** One writer at a time, also while there is no row to lock yet. */
    private static function lock(): void
    {
        DB::getDriverName() === 'pgsql' && DB::select("select pg_advisory_xact_lock(hashtext('coop_loan_permits'))");
    }

    /** @param array<string, mixed> $meta */
    private static function log(string $what, CoopLoanPermit $row, User $admin, array $meta): void
    {
        $where = $row->business_id === null ? 'platform' : 'business';
        Audit::record('admin.coop_loan.'.$what, $row, summary: __('coop_loan_permits.audit.'.$what.'_'.$where, ['name' => (string) $row->business?->name], 'bn'), meta: $meta, business: $row->business_id ?? false, actor: $admin, actorType: 'admin');
    }

    /** @param array<string, string> $values */
    private static function no(string $reason, array $values, string $field): CoopException
    {
        return new CoopException($reason, $values, $field, 'coop_loan_permits');
    }
}
