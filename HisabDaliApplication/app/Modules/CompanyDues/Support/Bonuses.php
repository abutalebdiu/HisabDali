<?php

namespace App\Modules\CompanyDues\Support;

use App\Models\Business;
use App\Models\Voucher;
use App\Models\VoucherLine;
use App\Modules\CompanyDues\Models\CompanyBonus;
use App\Modules\CompanyDues\Models\CompanyTerm;
use App\Modules\IncomeExpense\Support\CategoryVouchers;
use App\Modules\Ledger\Support\BooksLock;
use App\Modules\Ledger\Support\Money;
use App\Modules\Ledger\Support\SystemAccounts;
use App\Modules\Parties\Models\Party;
use App\Modules\Purchases\Support\PurchaseDues;
use App\Modules\Purchases\Support\PurchaseSettings;
use App\Modules\Vouchers\Support\Vouchers;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * M60.03 Commission of a company, in one press: a part written off what is
 * owed (voucher supplier_bonus, never more than is owed, the oldest purchase
 * first), and a part got in money (an ordinary income on the same heading).
 * company_bonuses only ties a voucher to a target; what stands and how much
 * is read from the voucher, so undoing it on any page is right here too.
 *
 * Added by hand (batch 36).
 */
final class Bonuses
{
    public const TYPE = 'supplier_bonus';

    /** What can be written off for a day: owed then and still owed now. */
    public static function most(Business $b, string $partyId, ?string $day = null): int
    {
        $owed = fn (?string $until) => -(int) DB::table('ledger_lines as l')->join('accounts as a', 'a.id', '=', 'l.account_id')->where('l.business_id', $b->getKey())->where('l.party_id', $partyId)->where('a.code', PurchaseSettings::account('payable'))
            ->when($until !== null, fn ($q) => $q->where('l.entry_date', '<=', $until))->selectRaw('coalesce(sum(l.debit), 0) - coalesce(sum(l.credit), 0) as net')->value('net');
        $now = $owed(null);

        return max(0, $day !== null && $day < CompanySettings::today() ? min($now, $owed($day)) : $now);
    }

    /**
     * $data: form_key, done_on, against_paisa, cash_paisa, account_id (where
     * the money went), company_target_id, note.
     *
     * @param  array<string, mixed>  $data
     * @return Collection<int, Voucher>
     *
     * @throws CompanyException and those of Vouchers
     */
    public static function write(Business $b, CompanyTerm $company, array $data, ?string $userId): Collection
    {
        $party = (string) $company->party_id;
        [$against, $cash] = [max(0, (int) ($data['against_paisa'] ?? 0)), max(0, (int) ($data['cash_paisa'] ?? 0))];
        $note = ($data['note'] ?? null) ?: null;

        return DB::transaction(function () use ($b, $company, $data, $userId, $party, $against, $cash, $note) {
            BooksLock::take((string) $b->getKey());
            // The company first, as a payment to it does: two at once wait for each other.
            Party::withoutGlobalScope('business')->whereKey($party)->lockForUpdate()->first();
            $again = CompanyBonus::query()->withoutGlobalScope('business')->where('business_id', $b->getKey())->where('form_key', $data['form_key'])->with('voucher')->get();

            if ($again->isNotEmpty()) {
                return $again->pluck('voucher');
            }
            if ($against + $cash === 0) {
                throw new CompanyException('nothing', [], 'against');
            }

            if ($cash > 0 && blank($data['account_id'] ?? null)) {
                throw new CompanyException('account', [], 'account_id');
            }

            $target = filled($data['company_target_id'] ?? null) ? Targets::find($b, $party, (string) $data['company_target_id']) : null;
            $most = self::most($b, $party, (string) $data['done_on']);

            if ($against > $most) {
                throw new CompanyException('over_owed', ['left' => Money::show($most)], 'against');
            }

            $made = collect();
            $income = (string) SystemAccounts::ensure($b, SupplierBonusType::INCOME)->getKey();

            if ($against > 0) {
                $made->push(Vouchers::create($b, self::TYPE, [
                    'voucher_date' => $data['done_on'], 'party_id' => $party, 'notes' => $note,
                    'meta' => array_filter(['allocations' => PurchaseDues::allocate($against, PurchaseDues::openPurchases((string) $b->getKey(), $party))]),
                ], [
                    ['line_kind' => VoucherLine::ACCOUNT, 'account_id' => $income, 'amount_paisa' => $against, 'side' => 'credit'],
                    ['line_kind' => VoucherLine::PAYMENT, 'account_id' => (string) SystemAccounts::ensure($b, SupplierBonusType::OWED)->getKey(), 'amount_paisa' => $against, 'party_id' => $party],
                ], $userId));
            }
            if ($cash > 0) {
                $made->push(CategoryVouchers::record($b, 'income', [
                    'voucher_date' => $data['done_on'], 'party_id' => $party, 'notes' => $note, 'lines' => [['account_id' => $income, 'amount_paisa' => $cash]], 'payments' => [['account_id' => $data['account_id'], 'amount_paisa' => $cash]],
                ], $userId));
            }

            foreach ($made as $voucher) {
                (new CompanyBonus)->forceFill(['business_id' => $b->getKey(), 'party_id' => $party, 'company_target_id' => $target?->getKey(), 'voucher_id' => $voucher->getKey(), 'form_key' => $data['form_key'], 'created_by' => $userId])->save();
            }

            return $made;
        }, 3);
    }

    /** Taken back with a reason; what is owed stands again. */
    public static function undo(Business $b, string $partyId, string $voucherId, string $reason, ?string $userId): Voucher
    {
        $row = collect(self::of($b, $partyId))->first(fn (array $r) => (string) $r['voucher']->getKey() === $voucherId) ?? abort(404);

        return Vouchers::reverse($row['voucher'], $reason, $userId);
    }

    /** Commissions that stand of one company, the latest first. @return list<array{voucher: Voucher, target_id: ?string, cash: bool}> */
    public static function of(Business $b, string $partyId): array
    {
        return self::standing(CompanyBonus::query()->withoutGlobalScope('business')->where('business_id', $b->getKey())->where('party_id', $partyId)->with('voucher')->get());
    }

    /** What was given for each target: target id => paisa, only those with something. @param list<string> $targetIds @return array<string, int> */
    public static function ofTargets(Business $b, array $targetIds): array
    {
        $rows = $targetIds === [] ? [] : self::standing(CompanyBonus::query()->withoutGlobalScope('business')->where('business_id', $b->getKey())->whereIn('company_target_id', $targetIds)->with('voucher')->get());

        return collect($rows)->groupBy('target_id')->map(fn ($list) => $list->sum(fn (array $r) => (int) $r['voucher']->total_paisa))->all();
    }

    /**
     * Money got as commission, put right on the page of incomes: the new
     * voucher takes the place of the old one, unless it is somebody else's
     * or something else now. Called by Vouchers::correct().
     */
    public static function follow(Voucher $old, Voucher $new): void
    {
        $row = CompanyBonus::query()->withoutGlobalScope('business')->where('voucher_id', $old->getKey())->first();

        if ($row !== null) {
            $same = (string) $new->party_id === (string) $row->party_id && VoucherLine::withoutGlobalScope('business')->where('voucher_id', $new->getKey())->where('account_id', (string) SystemAccounts::ensure((string) $new->business_id, SupplierBonusType::INCOME)->getKey())->exists();
            $same ? $row->forceFill(['voucher_id' => $new->getKey()])->save() : $row->delete();
        }
    }

    /** @param Collection<int, CompanyBonus> $rows @return list<array{voucher: Voucher, target_id: ?string, cash: bool}> */
    private static function standing(Collection $rows): array
    {
        return $rows->filter(fn (CompanyBonus $r) => $r->voucher->isPosted())->map(fn (CompanyBonus $r) => ['voucher' => $r->voucher, 'target_id' => $r->company_target_id, 'cash' => $r->voucher->voucher_type !== self::TYPE])
            ->sortByDesc(fn (array $r) => $r['voucher']->voucher_date->toDateString().' '.$r['voucher']->created_at)->values()->all();
    }
}
