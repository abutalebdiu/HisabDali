<?php

namespace App\Modules\CoopLoans\Support;

use App\Models\Business;
use App\Models\User;
use App\Modules\CoopLoans\Models\CoopLoan;
use App\Modules\CoopMembers\Support\CoopException;
use App\Modules\CoopMembers\Support\CoopSettings;
use App\Modules\CoopMembers\Support\Members;
use App\Modules\Parties\Models\Party;
use App\Modules\Parties\Models\PartyLink;
use App\Modules\Parties\Support\PartyLinks;
use App\Support\Audit\Audit;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * M49.03 A member asks, the society decides. Asking, changing and saying yes
 * need LoanGate to be open, asked here inside the transaction; saying no and
 * taking a request back do not. Who may do what is on the routes, except that
 * nobody says yes to a loan for himself, which is asked here. The change log
 * holds the number of the request, never who asked or how much. Added by hand
 * (batch 30).
 */
final class LoanRequests
{
    /**
     * @param  array{party_id: string, amount_paisa: int, asked_on: string, purpose?: ?string, freq: string, count: int, charge_kind: string, charge_value?: ?int, guarantors?: list<string>, note?: ?string, form_key?: ?string}  $data
     *
     * @throws CoopException
     */
    public static function ask(Business $business, array $data, string $userId): CoopLoan
    {
        return DB::transaction(function () use ($business, $data, $userId) {
            Members::lock($business);

            if (filled($data['form_key'] ?? null) && ($done = self::query($business)->where('form_key', $data['form_key'])->first()) !== null) {
                return $done;
            }

            LoanGate::assertOpen($business);
            $loan = (new CoopLoan)->forceFill(['business_id' => $business->getKey(), 'number' => (int) self::query($business)->max('number') + 1, 'form_key' => $data['form_key'] ?? null, 'created_by' => $userId]);
            self::write($business, $loan, $data);
            self::log('requested', $loan);

            return $loan;
        });
    }

    /** While nobody has decided yet. @param array<string, mixed> $data @throws CoopException */
    public static function change(CoopLoan $loan, array $data): CoopLoan
    {
        return self::step($loan, [CoopLoan::REQUESTED], function (CoopLoan $loan, Business $business) use ($data) {
            LoanGate::assertOpen($business);
            self::write($business, $loan, $data);
            self::log('changed', $loan);
        });
    }

    /**
     * The yes of the committee, written down by somebody with loan.approve. $total: the sum in paisa he saw on the page.
     *
     * @throws CoopException
     */
    public static function approve(CoopLoan $loan, string $day, string $words, User $user, ?int $total = null): CoopLoan
    {
        return self::step($loan, [CoopLoan::REQUESTED], function (CoopLoan $loan, Business $business) use ($day, $words, $user, $total) {
            LoanGate::assertOpen($business);
            self::isSelf($user, $loan->party) && throw self::no('own_loan', [], 'coop');
            Members::isActive($loan->party) || throw self::no('not_member', ['name' => (string) $loan->party->name], 'coop');

            // Changed on another phone while this page was open.
            if ($total !== null && $total !== $loan->totalPaisa()) {
                throw self::no('changed', [], 'coop');
            }

            LoanCheck::assertWithin($business, $loan);
            self::decide($loan, CoopLoan::APPROVED, $day, $words, (string) $user->getKey());
        });
    }

    /** @throws CoopException */
    public static function refuse(CoopLoan $loan, string $day, string $words, string $userId): CoopLoan
    {
        return self::step($loan, [CoopLoan::REQUESTED], fn (CoopLoan $loan) => self::decide($loan, CoopLoan::REFUSED, $day, $words, $userId));
    }

    /** The member does not want it any more, or a yes that is not paid out is taken back. @throws CoopException */
    public static function withdraw(CoopLoan $loan, string $words, string $userId): CoopLoan
    {
        return self::step($loan, [CoopLoan::REQUESTED, CoopLoan::APPROVED], fn (CoopLoan $loan) => self::decide($loan, CoopLoan::WITHDRAWN, CoopSettings::today(), $words, $userId));
    }

    /** Is the person at the screen the member himself (his own book linked to it, or the same mobile)? */
    public static function isSelf(User $user, Party $party): bool
    {
        $hash = PartyLinks::partyHash($party);

        return ($hash !== null && $hash === PartyLinks::userHash($user)) || ($party->mobile !== null && $party->mobile === $user->mobile)
            || PartyLink::query()->withoutGlobalScope('business')->where('party_id', $party->getKey())->where('user_id', $user->getKey())->where('status', PartyLink::LINKED)->exists();
    }

    /** @return Builder<CoopLoan> */
    public static function query(Business $business): Builder
    {
        return CoopLoan::query()->withoutGlobalScope('business')->where('coop_loans.business_id', $business->getKey());
    }

    /** @param array<string, mixed> $data */
    private static function write(Business $business, CoopLoan $loan, array $data): void
    {
        $member = Members::find($business, $data['party_id'] ?? null);
        $member !== null && Members::isActive($member) || throw self::no('not_member', ['name' => (string) $member?->name], 'party_id');
        $amount = (int) ($data['amount_paisa'] ?? 0);
        $amount > 0 || throw self::no('amount', [], 'amount');
        $freq = (string) ($data['freq'] ?? '');
        in_array($freq, CoopLoan::FREQS, true) || throw self::no('freq', [], 'freq');
        $count = $freq === 'once' ? 1 : (int) ($data['count'] ?? 0);
        $count > 0 || throw self::no('count', [], 'count');
        (string) $data['asked_on'] <= CoopSettings::today() || throw self::no('future', [], 'asked_on');
        $kind = in_array($data['charge_kind'] ?? null, CoopLoan::CHARGES, true) ? (string) $data['charge_kind'] : 'none';
        $value = $kind === 'none' ? null : (int) ($data['charge_value'] ?? 0);
        $value === 0 && throw self::no('charge', [], 'charge');
        $charge = LoanTerms::charge($amount, $kind, $value);
        LoanTerms::share($amount + $charge, $count) !== null || throw self::no('too_many', [], 'count');
        $sure = array_values(array_unique(array_map(strtolower(...), array_filter((array) ($data['guarantors'] ?? [])))));

        foreach ($sure as $id) {
            $person = Members::find($business, $id);

            if ($person === null || ! Members::isActive($person) || $id === (string) $member->getKey()) {
                throw self::no($person === null || $id !== (string) $member->getKey() ? 'surety' : 'surety_self', [], 'guarantors');
            }
        }

        $loan->forceFill([
            'party_id' => $member->getKey(), 'asked_on' => $data['asked_on'], 'amount_paisa' => $amount, 'purpose' => $data['purpose'] ?? null, 'freq' => $freq, 'count' => $count,
            'charge_kind' => $kind, 'charge_bp' => $kind === 'percent' ? $value : null, 'charge_paisa' => $charge, 'note' => $data['note'] ?? null,
        ])->save();
        $loan->setRelation('party', $member);
        DB::table('coop_loan_guarantors')->where('coop_loan_id', $loan->getKey())->delete();
        DB::table('coop_loan_guarantors')->insert(array_map(fn (string $id) => ['id' => (string) Str::uuid7(), 'business_id' => $business->getKey(), 'coop_loan_id' => $loan->getKey(), 'party_id' => $id, 'created_at' => now(), 'updated_at' => now()], $sure));
        $loan->unsetRelation('guarantors');
    }

    private static function decide(CoopLoan $loan, string $status, string $day, string $words, string $userId): void
    {
        trim($words) !== '' || throw self::no('words', [], 'words');
        $day <= CoopSettings::today() || throw self::no('future', [], 'day');
        $day >= $loan->asked_on->toDateString() || throw self::no('before', [], 'day');
        $loan->forceFill(['status' => $status, 'decided_on' => $day, 'decision_words' => trim($words), 'decided_by' => $userId, 'decided_at' => now()])->save();
        self::log($status, $loan);
    }

    /**
     * One step on a request: the society first, then the row, and only from these states.
     *
     * @param  list<string>  $from
     * @param  Closure(CoopLoan, Business): void  $do
     */
    private static function step(CoopLoan $loan, array $from, Closure $do): CoopLoan
    {
        return DB::transaction(function () use ($loan, $from, $do) {
            $business = Business::query()->findOrFail($loan->business_id);
            Members::lock($business);
            $row = self::query($business)->with('party')->lockForUpdate()->findOrFail($loan->getKey());
            in_array($row->status, $from, true) || throw self::no('state', ['state' => (string) __('coop_loans.status.'.$row->status)], 'coop');
            $do($row, $business);

            return $row;
        });
    }

    private static function log(string $what, CoopLoan $loan): void
    {
        Audit::record('community.association.loan.'.$what, $loan, summary: __('coop_loans.audit.'.$what, ['number' => $loan->numberLabel('bn')], 'bn'), business: $loan->business_id);
    }

    /** @param array<string, string> $values */
    private static function no(string $reason, array $values, string $field): CoopException
    {
        return new CoopException($reason, $values, $field, 'coop_loans');
    }
}
