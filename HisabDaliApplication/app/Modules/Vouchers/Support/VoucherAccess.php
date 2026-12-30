<?php

namespace App\Modules\Vouchers\Support;

use App\Models\Business;
use App\Models\Voucher;
use App\Modules\Funds\Support\Funds;
use App\Support\Access\Access;
use App\Support\Access\CurrentBusiness;
use Illuminate\Http\RedirectResponse;

/**
 * Who sees and reverses which vouchers in the panel (SRS R1 Part 4b
 * FR-M13.12-19, -21, FR-M13.09-03, FR-M13.12-15 stand-in):
 *  - the list shows the types whose view key (vouchers.view_keys) the
 *    member holds; owner money and inter-business only to the owner;
 *  - reversing needs core.ledger.voucher.reverse and the type's view key;
 *    owner types also need their own reverse key, and an inter-business
 *    pair needs the person to own the other business too;
 *  - when the business setting reversal_needs_owner_approval is on (or
 *    vouchers.owner_only_reverse), only the owner reverses, until the
 *    approval requests of M13.12 are built.
 */
final class VoucherAccess
{
    /** @var array<string, string> type of a voucher by its id, for mayOpen() */
    private static array $types = [];

    public static function viewKey(string $type): string
    {
        // Batch 31: funds belong to a mosque or to a building, each with its own permissions.
        if ($type === 'fund_move') {
            return Funds::key('fund.view');
        }

        return (string) (VoucherSettings::get('view_keys.'.$type) ?? 'core.ledger.account.view');
    }

    /** A voucher stays in the books when the module that wrote it is switched off later (batch 49), so Access::holds. */
    public static function canView(string $type): bool
    {
        return Access::holds(self::viewKey($type));
    }

    /** Batch 30 (M49.03): vouchers on what an association lent to a member, for who may not see such loans; batch 42 (M72.03): the same for money given ahead at a brick kiln. $sees, $dadons: when it was asked already. */
    public static function withoutMemberLoans(\Illuminate\Database\Eloquent\Builder $query, ?bool $sees = null, ?bool $dadons = null): \Illuminate\Database\Eloquent\Builder
    {
        foreach (['charge_account' => $sees ?? Access::allows('community.association.loan.view'), 'kept_by' => $dadons ?? Access::allows('commerce.brick.dadon.view')] as $column => $may) {
            $may || $query->whereNotExists(fn ($q) => $q->selectRaw('1')->from('loans')->whereColumn('loans.operation_id', 'vouchers.operation_id')->whereNotNull('loans.'.$column));
        }

        return $query;
    }

    /** May this member see this voucher: its type, and that it is not a member's loan he may not see (batch 30). */
    public static function canSee(Voucher $voucher): bool
    {
        return self::canView($voucher->voucher_type) && self::withoutMemberLoans(Voucher::query()->withoutGlobalScope('business')->whereKey($voucher->getKey()))->exists();
    }

    /**
     * May this member open the page of the voucher? For links (x-book-link, batch 51): as canSee(), but on a list it asks
     * nothing of the database for a voucher that is at hand, and once for one known by its id only.
     */
    public static function mayOpen(Voucher|string|null $voucher): bool
    {
        // Read with a few columns only (a page of materials used asks for the number): its type is looked up, else the link is gone for who may open it.
        if ($voucher instanceof Voucher && ! array_key_exists('voucher_type', $voucher->getAttributes())) {
            $voucher = (string) $voucher->getKey();
        }
        if (is_string($voucher)) {
            $type = self::$types[$voucher] ??= (string) Voucher::query()->withoutGlobalScope('business')->whereKey($voucher)->value('voucher_type');
            $voucher = $type === '' ? null : (new Voucher)->forceFill(['id' => $voucher, 'voucher_type' => $type]);
        }
        if ($voucher === null || ! self::canView((string) $voucher->voucher_type)) {
            return false;
        }

        // What an association or a brick kiln lent (withoutMemberLoans): only a voucher of a loan, in a business that has such loans.
        $noLoan = array_key_exists('operation_id', $voucher->getAttributes()) && $voucher->operation_id === null;

        return $noLoan || ! self::hasHiddenLoans() || self::canSee($voucher);
    }

    /** Has the open business loans that not everybody sees? Asked for every link of a list, so looked up once a request. */
    private static function hasHiddenLoans(): bool
    {
        $id = (string) CurrentBusiness::get()?->getKey();
        $have = (array) request()->attributes->get('vouchers.hidden_loans', []);

        if (! array_key_exists($id, $have)) {
            $have[$id] = \Illuminate\Support\Facades\DB::table('loans')->where('business_id', $id)->where(fn ($q) => $q->whereNotNull('charge_account')->orWhereNotNull('kept_by'))->exists();
            request()->attributes->set('vouchers.hidden_loans', $have);
        }

        return $have[$id];
    }

    /**
     * For the rows of a report (batch 51): the address of the voucher, or of the journal entry where there is none, when
     * this member may open that page, else null and the row stays plain text. For many rows call know() first.
     */
    public static function url(?string $voucherId, ?string $entryId = null): ?string
    {
        if ($voucherId !== null && $voucherId !== '') {
            return self::mayOpen($voucherId) ? route('panel.vouchers.show', $voucherId) : null;
        }

        return $entryId !== null && Access::allows('core.ledger.account.view') ? route('panel.journal.show', $entryId) : null;
    }

    /** Reads the types of many vouchers with one question. @param iterable<?string> $ids */
    public static function know(iterable $ids): void
    {
        $new = array_diff(array_unique(array_filter([...$ids])), array_keys(self::$types));

        foreach (array_chunk($new, 5000) as $some) {
            self::$types = Voucher::query()->withoutGlobalScope('business')->whereKey($some)->pluck('voucher_type', 'id')->all() + self::$types;
        }
    }

    /** @return list<string> types this member may see */
    public static function visibleTypes(): array
    {
        return array_values(array_filter(VoucherSettings::typeKeys(), fn (string $t) => self::canView($t)));
    }

    public static function canSeeLedger(): bool
    {
        return Access::allows((string) VoucherSettings::get('ledger_view_key'));
    }

    public static function isOwner(): bool
    {
        return (bool) CurrentBusiness::membership()?->isOwner();
    }

    /** Must the owner do every reversal here (setting, or owner approval asked by the business)? */
    public static function ownerOnlyReverse(?Business $business = null): bool
    {
        $business ??= CurrentBusiness::get();

        return (bool) VoucherSettings::get('owner_only_reverse') || (bool) $business?->setting('reversal_needs_owner_approval');
    }

    /** For a page that takes something back on its own button (batch 27). @throws VoucherException owner_must_reverse */
    public static function assertMayTakeBack(): void
    {
        if (self::ownerOnlyReverse() && ! self::isOwner()) {
            throw new VoucherException('owner_must_reverse', (string) __('vouchers.owner_must_reverse'), ['field' => 'reason']);
        }
    }

    /** The same for a button that has no VoucherException to catch: null, or back to the page with the words (batch 28). */
    public static function stopTakeBack(): ?RedirectResponse
    {
        return self::ownerOnlyReverse() && ! self::isOwner() ? back()->withInput()->with('error', __('vouchers.owner_must_reverse')) : null;
    }

    /** Null when the person may reverse the voucher, else the reason in words. */
    public static function reverseBlock(Voucher $voucher): ?string
    {
        if (! $voucher->isPosted()) {
            return __('vouchers.errors.already_reversed', ['number' => $voucher->number]);
        }

        if (! Access::allows('core.ledger.voucher.reverse') || ! self::canView($voucher->voucher_type)) {
            return __('vouchers.no_reverse_right');
        }

        $ownerKey = $voucher->voucher_type === 'fund_move' ? Funds::key('fund.manage') : VoucherSettings::get('owner_types.'.$voucher->voucher_type);
        if ($ownerKey !== null && ! Access::allows((string) $ownerKey)) {
            return __('vouchers.no_reverse_right');
        }

        // Batch 30 (M49.03): the money of a member's loan is undone only by who may do so on its own page.
        if (in_array($voucher->voucher_type, ['loan_given', 'loan_collected'], true) && ! Access::allows('community.association.loan.manage')
            && \Illuminate\Support\Facades\DB::table('loans')->where('operation_id', $voucher->operation_id)->whereNotNull('charge_account')->exists()) {
            return __('vouchers.no_reverse_right');
        }

        // Batch 42 (M72.03): the same for money given ahead at a brick kiln.
        if (in_array($voucher->voucher_type, ['loan_given', 'loan_collected'], true) && ! Access::allows('commerce.brick.dadon.manage')
            && \Illuminate\Support\Facades\DB::table('loans')->where('operation_id', $voucher->operation_id)->whereNotNull('kept_by')->exists()) {
            return __('vouchers.no_reverse_right');
        }

        if (self::ownerOnlyReverse() && ! self::isOwner()) {
            return __('vouchers.owner_must_reverse');
        }

        if ($voucher->pair_id !== null) {
            $other = $voucher->pairVoucher();
            $otherBusiness = $other ? Business::query()->find($other->business_id) : null;

            if (! $otherBusiness || ! InterBusiness::ownsBoth(auth()->id(), $voucher->business_id, $otherBusiness->getKey())) {
                return __('owner_money.errors.not_owner_of_both');
            }
        }

        return null;
    }
}
