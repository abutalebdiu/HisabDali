<?php

namespace App\Modules\Family\Support;

use App\Models\Account;
use App\Models\Business;
use App\Models\Voucher;
use App\Models\VoucherLine;
use App\Modules\Family\Models\FamilyMark;
use App\Modules\IncomeExpense\Support\IncomeExpenseSettings;
use App\Modules\Ledger\Support\SystemAccounts;
use App\Modules\Vouchers\Support\VoucherAccess;
use App\Modules\Vouchers\Support\Vouchers;
use App\Support\Access\CurrentBusiness;
use App\Support\Audit\Audit;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * M53.02 Writing the costs of a family. The sums go into the books: paid from
 * the money of the family = an expense like any other (M13.03), from a
 * member's own pocket = family_cost, money into the common purse =
 * family_give. For whom it is and who paid stands in family_marks, of which
 * this class is the only writer. An entry without a mark is common to all.
 *
 * Added by hand (batch 32).
 */
final class FamilyCosts
{
    /** "Given by members of the family". */
    public const GIVEN = '4988';

    public const POCKET = 'pocket';

    public const COMMON = 'common';

    // ------------------------------------------------------------- whose cost it is

    /** Whose cost a voucher is: a member, or null = common to all. For every page that writes an expense of a family. */
    public static function mark(Voucher $voucher, ?string $memberId, ?string $paidBy = null, ?string $userId = null): void
    {
        $business = CurrentBusiness::get()?->getKey() === $voucher->business_id ? CurrentBusiness::get() : Business::query()->find($voucher->business_id);

        if (! Family::on($business)) {
            return;
        }

        foreach (array_filter([$memberId, $paidBy]) as $id) {
            if (! Str::isUuid($id) || ! Members::query($business)->whereKey($id)->exists()) {
                throw new FamilyException('unknown_member', 'family_for');
            }
        }

        $mark = self::marks($business)->find($voucher->getKey()) ?? new FamilyMark;
        $mark->forceFill(['voucher_id' => $voucher->getKey(), 'business_id' => $business->getKey(), 'member_id' => $memberId, 'paid_by' => $paidBy ?? $mark->paid_by, 'created_by' => $mark->created_by ?? $userId ?? Auth::id()])->save();
    }

    /** The mark follows a corrected voucher (Vouchers::correct), whatever page corrected it. */
    public static function follow(Voucher $old, Voucher $new): void
    {
        // Batch 33 (M53.04): so does what is known of money from abroad, and what was ticked as paid from it.
        \App\Modules\FamilyRemits\Support\Remits::follow($old, $new);
        \App\Modules\FamilyRemits\Support\RemitUses::follow($old, $new);
        $mark = FamilyMark::query()->withoutGlobalScope('business')->find($old->getKey());

        if ($mark !== null && ! FamilyMark::query()->withoutGlobalScope('business')->whereKey($new->getKey())->exists()) {
            (new FamilyMark)->forceFill(['voucher_id' => $new->getKey()] + $mark->only(['business_id', 'member_id', 'paid_by', 'created_by']))->save();
        }
    }

    /** What the field family_for of family::partials.whose says: a member, or null = common. Refused in words when the reader may not write for that one. $keep: a stopped member it belonged to before. */
    public static function readFor(Request $request, ?string $keep = null): ?string
    {
        $business = CurrentBusiness::get();
        $said = $request->input('family_for');

        if (! Family::on($business)) {
            return null;
        }

        $rights = FamilyRights::mine();
        $id = is_string($said) && ! in_array($said, ['', self::COMMON], true) ? $said : null;

        // Who may write only the own costs writes the own, also when nothing was said.
        if ($id === null && $rights->sees === FamilyRights::OWN) {
            $id = $rights->memberId();
        }
        if (! $rights->mayFor($id) || ($id !== null && $id !== $keep && ! isset(Members::options($business, $rights->memberId())[$id]))) {
            throw ValidationException::withMessages(['family_for' => __('family.errors.unknown_member')]);
        }

        return $id;
    }

    /** Many entries marked at once, by who may change what others wrote. @param list<string> $voucherIds */
    public static function markMany(Business $business, array $voucherIds, ?string $memberId, string $userId): int
    {
        return DB::transaction(function () use ($business, $voucherIds, $memberId, $userId) {
            $vouchers = Voucher::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->whereIn('id', array_filter($voucherIds, Str::isUuid(...)))
                ->whereIn('id', FamilyBook::costVouchers($business))->lockForUpdate()->get();

            foreach ($vouchers as $voucher) {
                self::mark($voucher, $memberId, userId: $userId);
            }

            $vouchers->isNotEmpty() && Audit::record('home.family.cost.marked', summary: __('family.audit.marked', ['n' => $vouchers->count()], 'bn'), meta: ['vouchers' => $vouchers->modelKeys(), 'member_id' => $memberId], business: $business);

            return $vouchers->count();
        });
    }

    // ------------------------------------------------------------- writing

    /**
     * One cost. $data: head, paisa, day, words, key (uuid of the form), for (a member or null = common), from (POCKET or an
     * account), pocket_of (whose pocket; the writer's own when nothing is said).
     *
     * @param  array<string, mixed>  $data
     */
    public static function cost(Business $business, FamilyRights $rights, array $data, string $userId): Voucher
    {
        return DB::transaction(fn () => self::write($business, self::costParts($business, $rights, $data), $data, $userId));
    }

    /** Money put into the common purse. $data: account, paisa, day, words, key, by (a member). @param array<string, mixed> $data */
    public static function give(Business $business, FamilyRights $rights, array $data, string $userId): Voucher
    {
        return DB::transaction(fn () => self::write($business, self::giveParts($business, $rights, $data), $data, $userId));
    }

    /** The old entry is taken back and the right one written in its place. @param array<string, mixed> $data as for cost() or give() */
    public static function correct(Business $business, FamilyRights $rights, Voucher $old, array $data, string $userId): Voucher
    {
        return DB::transaction(function () use ($business, $rights, $old, $data, $userId) {
            $old = self::locked($business, $rights, $old, $userId);
            $parts = $old->voucher_type === 'family_give' ? self::giveParts($business, $rights, $data) : self::costParts($business, $rights, $data);
            $reason = (string) __('family.reasons.corrected', [], 'bn');

            if ($parts['type'] === $old->voucher_type) {
                $new = Vouchers::correct($old, $reason, self::header($data), $parts['lines'], $userId);
            } else {
                // From the own pocket to the money of the family, or back: another kind of entry.
                Vouchers::reverse($old, $reason, $userId);
                $new = Vouchers::create($business, $parts['type'], ['ref_voucher_id' => $old->getKey()] + self::header($data), $parts['lines'], $userId);
            }

            self::mark($new, $parts['for'], $parts['paid_by'], $userId);
            // The picture of the receipt (M52.01) stays with the entry that counts.
            \App\Modules\HomeMoney\Support\Receipts::move($old, $new);

            return $new;
        });
    }

    public static function undo(Business $business, FamilyRights $rights, Voucher $voucher, string $reason, string $userId): void
    {
        DB::transaction(fn () => Vouchers::reverse(self::locked($business, $rights, $voucher, $userId), $reason, $userId));
    }

    /** May the reader change or undo this entry on the pages of the family: the own one of the same day, others with spend.manage. */
    public static function mayChange(Voucher $voucher, FamilyRights $rights, ?string $memberId, string $userId): bool
    {
        if (! $voucher->isPosted() || ! in_array($voucher->voucher_type, Family::TYPES, true) || (VoucherAccess::ownerOnlyReverse() && ! VoucherAccess::isOwner())) {
            return false;
        }

        return $rights->manages() || ($rights->writes() && Family::ownToday($voucher, $userId) && ($voucher->voucher_type === 'family_give' || $rights->mayFor($memberId)));
    }

    /** Written with one heading and paid at once from one place, as the form of the family writes it; other ones are corrected on their own page. */
    public static function isPlain(Voucher $voucher): bool
    {
        $kinds = $voucher->lines->countBy('line_kind')->all();

        return match ($voucher->voucher_type) {
            'expense' => $kinds == [VoucherLine::ACCOUNT => 1, VoucherLine::PAYMENT => 1] && (int) $voucher->paid_paisa === (int) $voucher->total_paisa && $voucher->party_id === null && $voucher->operation_id === null && $voucher->asset_id === null,
            'family_cost' => $kinds == [VoucherLine::ACCOUNT => 1],
            default => $voucher->voucher_type === 'family_give',
        };
    }

    /**
     * Places money of the family is in, by name only. Who does not see everything gets the cash alone: which bank the
     * family uses is not theirs to know.
     *
     * @return array<string, string>
     */
    public static function places(Business $business, FamilyRights $rights): array
    {
        return Account::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->pickable()->where('is_payment_account', true)
            ->when(! $rights->seesAll(), fn ($q) => $q->where('subtype', 'cash'))->orderBy('code')->get()
            ->mapWithKeys(fn (Account $a) => [(string) $a->getKey() => $a->label()])->all();
    }

    /** Headings of costs by name: those used in the last 90 days first. @return array<string, string> */
    public static function headings(Business $business): array
    {
        $never = IncomeExpenseSettings::codes('not_offered.expense');
        $used = DB::table('voucher_lines as l')->join('vouchers as v', 'v.id', '=', 'l.voucher_id')->where('v.business_id', $business->getKey())->whereIn('v.voucher_type', ['expense', 'family_cost'])
            ->where('v.voucher_date', '>=', CarbonImmutable::parse(Family::today())->subDays(90)->toDateString())->where('l.line_kind', VoucherLine::ACCOUNT)->groupBy('l.account_id')->selectRaw('l.account_id, count(*) as n')->pluck('n', 'account_id');

        return Account::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->pickable()->headings('expense')->whereNotIn('code', $never)->get()
            ->sortByDesc(fn (Account $a) => (int) ($used[(string) $a->getKey()] ?? 0))->mapWithKeys(fn (Account $a) => [(string) $a->getKey() => $a->label()])->all();
    }

    // ------------------------------------------------------------- inside

    /** @return array{type: string, lines: list<array<string, mixed>>, for: ?string, paid_by: ?string} */
    private static function costParts(Business $business, FamilyRights $rights, array $data): array
    {
        $for = $data['for'] ?? null;

        if (! $rights->writes() || ! $rights->mayFor($for)) {
            throw new FamilyException('unknown_member', 'family_for');
        }
        if (! isset(self::headings($business)[(string) $data['head']])) {
            throw new FamilyException('unknown_heading', 'head');
        }

        $line = ['line_kind' => VoucherLine::ACCOUNT, 'account_id' => (string) $data['head'], 'amount_paisa' => (int) $data['paisa'], 'side' => 'debit'];

        if (($data['from'] ?? null) === self::POCKET) {
            SystemAccounts::ensure($business, self::GIVEN);

            return ['type' => 'family_cost', 'lines' => [$line], 'for' => $for, 'paid_by' => self::person($business, $rights, $data['pocket_of'] ?? null, 'pocket_of')];
        }
        if (! isset(self::places($business, $rights)[(string) ($data['from'] ?? '')])) {
            throw new FamilyException('unknown_place', 'from');
        }

        return ['type' => 'expense', 'lines' => [$line, ['line_kind' => VoucherLine::PAYMENT, 'account_id' => (string) $data['from'], 'amount_paisa' => (int) $data['paisa'], 'side' => 'credit']], 'for' => $for, 'paid_by' => null];
    }

    /** @return array{type: string, lines: list<array<string, mixed>>, for: null, paid_by: string} */
    private static function giveParts(Business $business, FamilyRights $rights, array $data): array
    {
        if (! $rights->writes() || ! isset(self::places($business, $rights)[(string) $data['account']])) {
            throw new FamilyException('unknown_place', 'account');
        }

        SystemAccounts::ensure($business, self::GIVEN);

        return ['type' => 'family_give', 'lines' => [['line_kind' => VoucherLine::PAYMENT, 'account_id' => (string) $data['account'], 'amount_paisa' => (int) $data['paisa']]], 'for' => null,
            'paid_by' => self::person($business, $rights, $data['by'] ?? null, 'by')];
    }

    /** Whose pocket: the own one, or that of any member for who sees everything. */
    private static function person(Business $business, FamilyRights $rights, ?string $id, string $field): string
    {
        $id = $id !== null && $id !== '' ? $id : $rights->memberId();

        if ($id === null || (! $rights->seesAll() && $id !== $rights->memberId()) || ! isset(Members::options($business, $rights->memberId())[$id])) {
            throw new FamilyException('unknown_member', $field);
        }

        return $id;
    }

    /** @param array{type: string, lines: list<array<string, mixed>>, for: ?string, paid_by: ?string} $parts */
    private static function write(Business $business, array $parts, array $data, string $userId): Voucher
    {
        // Two presses of one form: the second waits and finds what the first wrote.
        blank($data['key'] ?? null) || DB::select('SELECT pg_advisory_xact_lock(hashtext(?))', ['family.form.'.strtolower((string) $data['key'])]);
        $voucher = Vouchers::create($business, $parts['type'], self::header($data) + ['client_uuid' => $data['key'] ?? null], $parts['lines'], $userId);

        // The same form sent again gives the first entry back; its mark stays.
        if (! self::marks($business)->whereKey($voucher->getKey())->exists()) {
            self::mark($voucher, $parts['for'], $parts['paid_by'], $userId);
        }

        return $voucher;
    }

    /** @return array<string, mixed> */
    private static function header(array $data): array
    {
        return ['voucher_date' => $data['day'], 'notes' => ($data['words'] ?? '') !== '' ? $data['words'] : null];
    }

    /** The entry as it is now, when the reader may change it. */
    private static function locked(Business $business, FamilyRights $rights, Voucher $voucher, string $userId): Voucher
    {
        $voucher = Voucher::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->whereKey($voucher->getKey())->lockForUpdate()->with('lines')->firstOrFail();

        if (! self::mayChange($voucher, $rights, self::marks($business)->find($voucher->getKey())?->member_id, $userId)) {
            throw new FamilyException('not_yours');
        }

        return $voucher;
    }

    private static function marks(Business $business): \Illuminate\Database\Eloquent\Builder
    {
        return FamilyMark::query()->withoutGlobalScope('business')->where('business_id', $business->getKey());
    }
}
