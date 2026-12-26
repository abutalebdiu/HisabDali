<?php

namespace App\Modules\SackAdvances\Support;

use App\Models\Business;
use App\Models\User;
use App\Modules\IncomeExpense\Support\CategoryVouchers;
use App\Modules\Parties\Models\Party;
use App\Modules\Reports\Support\ReportAccess;
use App\Modules\SackAdvances\Models\SackAdvancePermit;
use App\Support\Audit\Audit;
use Illuminate\Support\Facades\DB;

/**
 * M61.04 The only writer of sack_advance_permits, for a platform admin with
 * admin.sack_advance.update (asked here again, not only on the route).
 * Nothing is opened without who gave the paper, its number, its day, who
 * checked it and what it says. A new paper takes the place of the one before
 * of the same lender. Every step is in the change log. Added by hand (batch 37).
 */
final class AdvancePermits
{
    private const KEY = 'admin.sack_advance.update';

    /**
     * Open the platform ($business null, kind opinion) or one lender of one
     * storage; the lender becomes a person of the storage's list.
     *
     * @param  array{kind?: string, lender_name?: ?string, given_by?: ?string, number?: ?string, issued_on?: ?string, valid_until?: ?string, no_end?: bool, checked_by?: ?string, words?: ?string}  $data
     *
     * @throws AdvanceException
     */
    public static function open(?Business $business, array $data, User $admin): SackAdvancePermit
    {
        self::may($admin);
        $today = AdvanceSettings::today();
        $kind = $business === null ? SackAdvancePermit::OPINION : (string) ($data['kind'] ?? '');
        $text = fn (string $k) => trim((string) ($data[$k] ?? ''));

        if ($business !== null && ! in_array($kind, SackAdvancePermit::KINDS, true)) {
            throw self::no('kind', [], 'kind');
        }

        foreach ([...($business === null ? [] : ['lender_name']), 'given_by', 'number', 'issued_on', 'checked_by', 'words'] as $box) {
            $text($box) !== '' || throw self::no('needed', ['field' => (string) __('sack_advance_permits.fields.'.$box)], $box);
        }

        $text('issued_on') <= $today || throw self::no('future', [], 'issued_on');
        $until = $text('valid_until') ?: null;

        if ($until === null && empty($data['no_end'])) {
            throw self::no('until', [], 'valid_until');
        }

        if ($until !== null && ($until < $today || $until < $text('issued_on'))) {
            throw self::no('over', [], 'valid_until');
        }

        if ($business !== null && ! in_array('M61', $business->enabledModules(), true)) {
            throw self::no('not_storage', [], 'permit');
        }

        return DB::transaction(function () use ($business, $kind, $text, $until, $admin) {
            self::lock();
            $lender = $business === null ? null : self::lender($business, $text('lender_name'));
            $old = SackAdvancePermit::query()->notShut()->where('business_id', $business?->getKey())->where('lender_party_id', $lender?->getKey())->lockForUpdate()->first();
            $old?->forceFill(['shut_at' => now(), 'shut_by' => $admin->getKey(), 'shut_reason' => (string) __('sack_advance_permits.replaced', [], 'bn')])->save();
            $row = (new SackAdvancePermit)->forceFill([
                'business_id' => $business?->getKey(), 'lender_party_id' => $lender?->getKey(), 'kind' => $kind, 'given_by' => $text('given_by'), 'number' => $text('number'), 'issued_on' => $text('issued_on'),
                'valid_until' => $until, 'checked_by' => $text('checked_by'), 'words' => $text('words'), 'opened_by' => $admin->getKey(),
            ]);
            $row->save();
            self::log('opened', $row, $admin, ['kind' => $kind, 'number' => $row->number, 'issued_on' => $text('issued_on'), 'valid_until' => $until]);

            return $row;
        });
    }

    /** Shut at once; what exists can still be paid back and let go. @throws AdvanceException */
    public static function shut(SackAdvancePermit $permit, string $reason, User $admin): SackAdvancePermit
    {
        self::may($admin);
        $reason = trim($reason);
        mb_strlen($reason) >= 5 || throw self::no('reason', [], 'reason');

        return DB::transaction(function () use ($permit, $reason, $admin) {
            self::lock();
            $row = SackAdvancePermit::query()->whereKey($permit->getKey())->lockForUpdate()->firstOrFail();

            // Two admins at the same moment: the first reason stays.
            if ($row->shut_at !== null) {
                return $row;
            }

            $row->forceFill(['shut_at' => now(), 'shut_by' => $admin->getKey(), 'shut_reason' => $reason])->save();
            self::log('shut', $row, $admin, ['reason' => $reason]);

            return $row;
        });
    }

    /** The opinion that counts for the platform, also when its last day is over. */
    public static function platform(): ?SackAdvancePermit
    {
        return SackAdvancePermit::query()->notShut()->whereNull('business_id')->first();
    }

    /** The lender by name: the one of an earlier paper of this storage, else new; never somebody else of the list who has the same name. */
    private static function lender(Business $b, string $name): Party
    {
        $name = mb_substr($name, 0, 100);
        $old = Party::query()->withoutGlobalScope('business')->where('business_id', $b->getKey())->whereIn('id', SackAdvancePermit::query()->where('business_id', $b->getKey())->select('lender_party_id'))->whereRaw('lower(name) = ?', [mb_strtolower($name)])->first();

        if ($old !== null) {
            return $old;
        }

        $party = new Party(['name' => $name]);
        $party->forceFill(['business_id' => $b->getKey()])->save();
        CategoryVouchers::giveRole((string) $party->getKey(), 'lender');

        return $party;
    }

    private static function may(User $admin): void
    {
        ReportAccess::adminHolds($admin, self::KEY) || throw self::no('not_you', [], 'permit');
    }

    /** One writer at a time, also while there is no row to lock yet. */
    private static function lock(): void
    {
        DB::getDriverName() === 'pgsql' && DB::select("select pg_advisory_xact_lock(hashtext('sack_advance_permits'))");
    }

    /** @param array<string, mixed> $meta */
    private static function log(string $what, SackAdvancePermit $row, User $admin, array $meta): void
    {
        $where = $row->business_id === null ? 'platform' : 'business';
        Audit::record('admin.sack_advance.'.$what, $row, summary: __('sack_advance_permits.audit.'.$what.'_'.$where, ['name' => (string) $row->business?->name, 'lender' => (string) $row->lender?->name], 'bn'), meta: $meta, business: $row->business_id ?? false, actor: $admin, actorType: 'admin');
    }

    /** @param array<string, string> $values */
    private static function no(string $reason, array $values, string $field): AdvanceException
    {
        return new AdvanceException($reason, $values, $field, 'sack_advance_permits');
    }
}
