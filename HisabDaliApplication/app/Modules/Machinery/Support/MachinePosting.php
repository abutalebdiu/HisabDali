<?php

namespace App\Modules\Machinery\Support;

use App\Models\Account;
use App\Models\JournalEntry;
use App\Modules\Ledger\Support\Posting;
use App\Modules\Machinery\Models\MachineCost;
use App\Modules\Machinery\Models\MachineUse;
use App\Modules\Parties\Models\Party;
use App\Support\Audit\Audit;

/**
 * The money side of M07.04, always through the Ledger's Posting service
 * (SRS R1 Part 3b M07.04 section 5 [PROPOSED-G4]):
 *
 *   hire in   expense.v1  Dr charge account by kind of work (cycle, plot or the rented machine)
 *                         Cr payment account (paid part) / Cr 2010 Payable (owner, the rest)
 *   hire out  income.v1   Dr payment account (received part) / Dr 1100 Receivable (hirer, the rest)
 *                         Cr 4030 Machine hire income (the machine)
 *   own use   nothing (BR-M07.04-08)
 *   cost      expense.v1  Dr 5180 fuel, 5190 repairs or 5290 other (the machine, and the cycle if any)
 *                         Cr payment account / Cr 2010 Payable (shop or mechanic)
 *
 * A use's source event is "hire_<revision>"; a change of a posting field
 * reverses it and posts the next revision (BR-M07.04-06, OI-70). Callers
 * wrap every call in DB::transaction, so a PostingException rolls the save
 * back.
 */
class MachinePosting
{
    /** The charge account code of a use: from the kind of work for hire in (BR-M07.04-03), 4030 for hire out. */
    public static function chargeAccount(string $useKind, string $workKind, ?string $businessId = null): ?string
    {
        if ($useKind === MachineUse::HIRE_OUT) {
            return (string) MachinerySettings::get('hire_out_account');
        }
        if ($useKind !== MachineUse::HIRE_IN) {
            return null;
        }

        $code = MachinerySettings::hireInAccount($workKind);

        // A chart without that heading (another template) falls back to machine hire.
        if ($businessId !== null && ! self::accountExists($businessId, $code)) {
            $code = MachinerySettings::hireInAccount('others');
        }

        return $code;
    }

    public static function accountExists(string $businessId, string $code): bool
    {
        return Account::withoutGlobalScope('business')->where('business_id', $businessId)->where('code', $code)->exists();
    }

    /** "৫১৬০ জমি চাষ": the heading the amount goes to (MSG-M07.04-09). */
    public static function accountLabel(?string $code): string
    {
        if (! $code) {
            return '';
        }

        $account = Account::query()->where('code', $code)->first();

        return $account ? $account->optionLabel() : $code;
    }

    /** Post the current revision of a hire. Null for own use, a cancelled use or ৳0.00. */
    public static function postUse(MachineUse $use): ?JournalEntry
    {
        if (! $use->isHire() || $use->isCancelled() || (int) $use->amount_paisa <= 0) {
            return null;
        }

        $use->loadMissing(['party', 'machine']);
        $amount = (int) $use->amount_paisa;
        $paid = (int) $use->paid_paisa;
        $due = $amount - $paid;
        $memo = self::memo(__('machine_uses.memo.'.$use->use_kind, [
            'party' => $use->party?->name,
            'work' => __('machine_uses.options.work_kind.'.$use->work_kind, [], 'bn').($use->work ? ' · '.$use->work : ''),
        ], 'bn'));

        if ($use->use_kind === MachineUse::HIRE_IN) {
            // BR-M07.04-10: the cycle's plot, or with no cycle the rented machine.
            $asset = $use->operation_id ? ($use->plot_id ?? $use->asset_id) : $use->asset_id;
            $lines = [['account' => $use->charge_account_code, 'debit' => $amount, 'operation_id' => $use->operation_id, 'asset_id' => $asset]];
            if ($paid > 0) {
                $lines[] = ['account' => $use->payment_account_id, 'credit' => $paid];
            }
            if ($due > 0) {
                $lines[] = ['account' => MachinerySettings::get('payable'), 'credit' => $due, 'party_id' => $use->party_id];
            }
            $rule = 'expense.v1';
        } else {
            $lines = [];
            if ($paid > 0) {
                $lines[] = ['account' => $use->payment_account_id, 'debit' => $paid];
            }
            if ($due > 0) {
                $lines[] = ['account' => MachinerySettings::get('receivable'), 'debit' => $due, 'party_id' => $use->party_id];
            }
            $lines[] = ['account' => $use->charge_account_code, 'credit' => $amount, 'asset_id' => $use->asset_id];
            $rule = 'income.v1';
        }

        return Posting::post(
            business: $use->business_id,
            date: $use->used_on->toDateString(),
            lines: $lines,
            source: $use,
            memo: $memo,
            event: $use->postingEvent(),
            rule: $rule,
        );
    }

    /** Reverse the posting of one revision of a use, if there is one. */
    public static function reverseUse(MachineUse $use, string $reason, ?int $revision = null): ?JournalEntry
    {
        $entry = Posting::find($use->business_id, $use, $use->postingEvent($revision));

        if ($entry === null || $entry->isReversed()) {
            return null;
        }

        return Posting::reverse($entry, $reason);
    }

    /** Save a new use, post it and give the party its role (FR-M07.04-12). */
    public static function createUse(MachineUse $use): MachineUse
    {
        $use->save();
        self::postUse($use);
        self::addRole($use);

        return $use;
    }

    /**
     * Apply an edit: reverse and post the next revision when a posting field
     * changed (BR-M07.04-06), else only save.
     *
     * @return array{replaced: bool, before: array<string, mixed>}
     */
    public static function updateUse(MachineUse $use, string $reason): array
    {
        $dirty = array_keys($use->getDirty());
        $before = array_intersect_key($use->getOriginal(), array_flip($dirty));
        $replace = $use->isHire() && array_intersect($dirty, MachineUse::POSTING_FIELDS) !== [];

        if (! $replace) {
            $use->save();

            return ['replaced' => false, 'before' => $before];
        }

        self::reverseUse($use, $reason, (int) $use->getRawOriginal('revision'));
        $use->revision = (int) $use->getRawOriginal('revision') + 1;
        $use->save();
        self::postUse($use);
        self::addRole($use);

        return ['replaced' => true, 'before' => $before];
    }

    /** Cancel with a reason: the posting is reversed (BR-M07.04-07). */
    public static function cancelUse(MachineUse $use, string $reason): void
    {
        self::reverseUse($use, $reason);
        $use->forceFill([
            'status' => MachineUse::CANCELLED,
            'cancel_reason' => $reason,
            'cancelled_at' => now(),
            'cancelled_by' => auth()->id(),
        ])->save();
    }

    /** The cost of an own machine (fuel, repair, other). */
    public static function postCost(MachineCost $cost): ?JournalEntry
    {
        $cost->loadMissing(['party', 'machine']);
        $amount = (int) $cost->amount_paisa;
        $paid = (int) $cost->paid_paisa;
        $due = $amount - $paid;

        $lines = [['account' => $cost->account_code, 'debit' => $amount, 'asset_id' => $cost->asset_id, 'operation_id' => $cost->operation_id]];
        if ($paid > 0) {
            $lines[] = ['account' => $cost->payment_account_id, 'credit' => $paid];
        }
        if ($due > 0) {
            $lines[] = ['account' => MachinerySettings::get('payable'), 'credit' => $due, 'party_id' => $cost->party_id];
        }

        return Posting::post(
            business: $cost->business_id,
            date: $cost->spent_on->toDateString(),
            lines: $lines,
            source: $cost,
            memo: self::memo(__('machine_costs.memo', [
                'kind' => __('machine_costs.options.cost_kind.'.$cost->cost_kind, [], 'bn'),
                'machine' => $cost->machine?->label(),
            ], 'bn')),
            rule: 'expense.v1',
        );
    }

    /** Save a cost, post it, and give a supplier on credit its role. */
    public static function createCost(MachineCost $cost): MachineCost
    {
        $cost->save();
        self::postCost($cost);

        if ($cost->party_id) {
            self::ensureRole($cost->party_id, 'supplier', $cost);
        }

        return $cost;
    }

    public static function cancelCost(MachineCost $cost, string $reason): void
    {
        $entry = Posting::find($cost->business_id, $cost);
        if ($entry !== null && ! $entry->isReversed()) {
            Posting::reverse($entry, $reason);
        }

        $cost->forceFill([
            'status' => MachineCost::CANCELLED,
            'cancel_reason' => $reason,
            'cancelled_at' => now(),
            'cancelled_by' => auth()->id(),
        ])->save();
    }

    /** supplier for hire in, customer for hire out (FR-M07.04-12). */
    private static function addRole(MachineUse $use): void
    {
        $role = match ($use->use_kind) {
            MachineUse::HIRE_IN => 'supplier',
            MachineUse::HIRE_OUT => 'customer',
            default => null,
        };

        if ($role && $use->party_id) {
            self::ensureRole($use->party_id, $role, $use);
        }
    }

    private static function ensureRole(string $partyId, string $role, $subject): void
    {
        $party = Party::query()->find($partyId);

        if ($party && ! $party->roles()->where('role_key', $role)->exists()) {
            $party->roles()->create(['role_key' => $role]);
            Audit::record('core.party.party.role_added', $party,
                summary: __('machine_uses.audit_role_added', ['name' => $party->name, 'role' => __('parties.roles.'.$role, [], 'bn')], 'bn'),
                meta: ['role' => $role, 'source' => $subject->getTable()]);
        }
    }

    private static function memo(string $text): string
    {
        return mb_substr($text, 0, 250);
    }
}
