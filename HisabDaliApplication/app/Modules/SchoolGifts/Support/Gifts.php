<?php

namespace App\Modules\SchoolGifts\Support;

use App\Models\Business;
use App\Models\VoucherLine;
use App\Modules\ClubGifts\Support\Foreign;
use App\Modules\ClubGifts\Support\Gifts as Givers;
use App\Modules\CommunityPeople\Support\CommunityException;
use App\Modules\CommunityPeople\Support\People;
use App\Modules\Funds\Models\Fund;
use App\Modules\Funds\Support\Funds;
use App\Modules\Ledger\Support\SystemAccounts;
use App\Modules\Parties\Models\Party;
use App\Modules\SchoolGifts\Models\SchoolGift;
use App\Modules\Vouchers\Support\VoucherException;
use App\Modules\Vouchers\Support\Vouchers;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Facades\DB;

/**
 * M73.05 The only writer of money given to a school or madrasa: one voucher
 * school_gift and one row beside it. What came in is always read from the
 * ledger, so an entry that is taken back, from whatever page, counts no more.
 *
 * A donor is a party with the role donor (People::add), or the one without a
 * name. Zakat goes into the fund for zakat; into another one only after a
 * yes. Who gave from abroad is refused: that needs a permission first
 * (ClubGifts\Support\Foreign). Who gave how much is private: it is shown
 * under education.school.gift.view only and stands in no notice and no line
 * of the change log. Added by hand (batch 43).
 */
final class Gifts
{
    /** The fund that fits the kind, when none was chosen. */
    public const AUTO = 'auto';

    /**
     * Money somebody gives. A form sent twice (form_key) writes it once.
     *
     * @param  array<string, mixed>  $data  kind; who (known, new, nameless), party_id or name, mobile, village, same, again; paisa, account_id, day, words, hide_name, fund_id (AUTO, '' = general, or an id), zakat_yes, form_key
     *
     * @throws CommunityException|VoucherException|\App\Modules\Ledger\Support\PostingException kind, who, name_needed, fund, zakat_fund, abroad
     */
    public static function take(Business $business, array $data, string $userId): SchoolGift
    {
        return DB::transaction(function () use ($business, $data, $userId) {
            DB::select('select pg_advisory_xact_lock(hashtext(?))', ['school.gift:'.$data['form_key']]);

            if (($done = self::rows($business)->where('form_key', $data['form_key'])->first()) !== null) {
                return $done;
            }

            $kind = (string) $data['kind'];
            in_array($kind, SchoolGift::KINDS, true) || throw self::no('kind', [], 'kind');
            $fund = self::fund($business, (string) ($data['fund_id'] ?? self::AUTO), $kind);

            if ($kind === SchoolGift::ZAKAT && $fund?->kind !== Fund::ZAKAT && ! ($data['zakat_yes'] ?? false)) {
                throw self::no('zakat_fund', ['fund' => $fund?->name ?? Funds::name(null)], 'zakat_yes');
            }

            $party = self::giver($business, $kind, $data, $userId);
            Foreign::isFrom($party) && throw self::no('abroad', ['name' => (string) $party->name], 'party_id');
            SystemAccounts::ensure($business, SchoolGiftType::ACCOUNTS[$kind]);

            $voucher = Vouchers::create($business, 'school_gift', [
                'voucher_date' => $data['day'], 'party_id' => $party->getKey(), 'fund_id' => $fund?->getKey(), 'notes' => $data['words'] ?? null, 'meta' => ['kind' => $kind],
            ], [['line_kind' => VoucherLine::PAYMENT, 'account_id' => $data['account_id'], 'amount_paisa' => (int) $data['paisa']]], $userId);

            $row = new SchoolGift;
            $row->forceFill(['business_id' => $business->getKey(), 'voucher_id' => $voucher->getKey(), 'kind' => $kind, 'hide_name' => ($data['who'] ?? null) === 'nameless' || ($data['hide_name'] ?? false), 'form_key' => $data['form_key'], 'created_by' => $userId])->save();

            return $row->setRelation('voucher', $voucher);
        });
    }

    /** Taken back, with the reason. A fund that spent the money already says no (Funds). */
    public static function reverse(SchoolGift $gift, string $reason, string $userId): void
    {
        Vouchers::reverse($gift->voucher, $reason, $userId);
    }

    // ---------------------------------------------------------------- reading

    /** All rows of a business, for the pages. */
    public static function rows(Business $business): Builder
    {
        return SchoolGift::query()->withoutGlobalScope('business')->where('school_gifts.business_id', $business->getKey());
    }

    /** Lines of the books that belong to a gift (l, with its account a and row g), also those that take it back. */
    public static function ledger(Business $business, ?string $from = null, ?string $until = null): QueryBuilder
    {
        return DB::table('ledger_lines as l')->join('ledger_entries as e', 'e.id', '=', 'l.entry_id')->join('accounts as a', 'a.id', '=', 'l.account_id')->join('school_gifts as g', 'g.voucher_id', '=', 'e.voucher_id')
            ->where('l.business_id', $business->getKey())->when($from !== null, fn ($q) => $q->where('l.entry_date', '>=', $from))->when($until !== null, fn ($q) => $q->where('l.entry_date', '<=', $until));
    }

    /** What was given in a time, by kind. @return array<string, int> kind => paisa */
    public static function figures(Business $business, string $from, string $until): array
    {
        $sums = self::ledger($business, $from, $until)->where('a.is_payment_account', true)->groupBy('g.kind')->selectRaw('g.kind, sum(l.debit) - sum(l.credit) as paisa')->pluck('paisa', 'kind');

        return collect(SchoolGift::KINDS)->mapWithKeys(fn (string $kind) => [$kind => (int) ($sums[$kind] ?? 0)])->all();
    }

    /** Donors of now by name; more than fit are found by searching. @return array<string, string> */
    public static function givers(Business $business, string $words = '', bool $mobiles = false, ?string $keep = null): array
    {
        return Givers::givers($business, [People::DONOR], $words, $mobiles, $keep);
    }

    // ------------------------------------------------------------------ steps

    /** @param array<string, mixed> $data @throws CommunityException who, name_needed */
    private static function giver(Business $business, string $kind, array $data, string $userId): Party
    {
        return match ($data['who'] ?? 'known') {
            // Who gives a grant is written on its papers.
            'nameless' => $kind === SchoolGift::GRANT ? throw self::no('name_needed', [], 'who') : People::anonymous($business),
            'new' => People::add($business, People::DONOR, array_intersect_key($data, array_flip(['name', 'mobile', 'village', 'same', 'again'])), $userId),
            default => Givers::known($business, (string) ($data['party_id'] ?? ''), [People::DONOR]) ?? throw self::no('who', [], 'party_id'),
        };
    }

    /** @throws CommunityException fund */
    private static function fund(Business $business, string $asked, string $kind): ?Fund
    {
        $funds = Funds::active($business)->keyBy(fn (Fund $f) => (string) $f->getKey());

        if ($asked === self::AUTO) {
            return $kind === SchoolGift::ZAKAT ? $funds->firstWhere('kind', Fund::ZAKAT) : null;
        }

        return $asked === '' ? null : ($funds->get($asked) ?? throw self::no('fund', [], 'fund_id'));
    }

    /** @param array<string, string> $values */
    private static function no(string $reason, array $values, string $field): CommunityException
    {
        return new CommunityException($reason, $values, $field, 'school_gifts');
    }
}
