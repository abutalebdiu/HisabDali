<?php

namespace App\Modules\MosqueDonations\Support;

use App\Models\Account;
use App\Models\Business;
use App\Models\Voucher;
use App\Models\VoucherLine;
use App\Modules\ClubGifts\Support\Foreign;
use App\Modules\CommunityPeople\Support\CommunityException;
use App\Modules\CommunityPeople\Support\People;
use App\Modules\CommunityPeople\Support\PeopleList;
use App\Modules\Funds\Models\Fund;
use App\Modules\Funds\Support\Funds;
use App\Modules\Ledger\Support\PostingException;
use App\Modules\Ledger\Support\SystemAccounts;
use App\Modules\MosqueDonations\Models\MosqueDonation;
use App\Modules\Parties\Models\Party;
use App\Modules\RegularDues\Support\DuePlans;
use App\Modules\Vouchers\Support\VoucherException;
use App\Modules\Vouchers\Support\Vouchers;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * M48.02 The only writer of money given to a mosque: a gift of somebody, a
 * counted box, and the money of a collecting sheet. Each is one voucher
 * mosque_donation and one row beside it. What came in is always read from the
 * ledger, so a gift that is taken back, from whatever page, counts no more.
 *
 * Who gave how much is private: it is shown under community.mosque.donation
 * .view only and stands in no notice and no line of the change log. Added by
 * hand (batch 30).
 */
final class Donations
{
    /** What a fund on the form means that is left to the kind and the project. */
    public const AUTO = 'auto';

    /** Kinds that belong into a fund of their own, and the kind of that fund. Fitra: to be confirmed by a scholar. */
    private const FUND_KINDS = [MosqueDonation::ZAKAT => Fund::ZAKAT, MosqueDonation::FITRA => Fund::ZAKAT, MosqueDonation::ORPHAN => Fund::ORPHAN];

    /**
     * Money somebody gives. A form sent twice (form_key) writes it once.
     *
     * @param  array<string, mixed>  $data  who (known, new, nameless), party_id or name, mobile, village, same, again; kind, kind_words, paisa,
     *                                      account_id, fund_id (AUTO, null = general, or an id), operation_id, words, day, hide_name, zakat_yes, form_key
     *
     * @throws DonationException|CommunityException|VoucherException|PostingException
     */
    public static function take(Business $business, array $data, string $userId): MosqueDonation
    {
        return DB::transaction(function () use ($business, $data, $userId) {
            if (($done = self::before($business, $data['form_key'] ?? null)) !== null) {
                return $done;
            }

            $kind = (string) $data['kind'];
            in_array($kind, MosqueDonation::GIVEN, true) || throw new DonationException('kind', [], 'kind');
            $party = self::giver($business, $data, $userId);

            if ($kind === MosqueDonation::SUBSCRIPTION) {
                ($data['who'] ?? null) === 'nameless' && throw new DonationException('subscription_name', [], 'who');
                DuePlans::of($business, DuePlans::SUBSCRIPTION, [(string) $party->getKey()])->isEmpty() && throw new DonationException('no_plan', ['name' => (string) $party->name], 'kind');
            }

            $project = self::project($business, $data['operation_id'] ?? null);
            $fund = self::fund($business, $kind, $project, $data['fund_id'] ?? null);

            if (isset(self::FUND_KINDS[$kind]) && self::FUND_KINDS[$kind] === Fund::ZAKAT && ! ($data['zakat_yes'] ?? false)) {
                $project !== null && throw new DonationException('zakat_project', ['kind' => __('mosque_donations.kinds.'.$kind)], 'zakat_yes');
                $fund?->kind === Fund::ZAKAT || throw new DonationException('zakat_fund', ['kind' => __('mosque_donations.kinds.'.$kind), 'fund' => Funds::name($fund?->getKey())], 'zakat_yes');
            }

            return self::write($business, $kind, $party, (int) $data['paisa'], (string) $data['account_id'], (string) $data['day'], $fund, $project, $data['words'] ?? null, [
                'kind_words' => $kind === MosqueDonation::OTHER ? ($data['kind_words'] ?? null) : null, 'hide_name' => ($data['who'] ?? null) === 'nameless' || ($data['hide_name'] ?? false), 'form_key' => $data['form_key'] ?? null,
            ], $userId);
        });
    }

    /**
     * What a box held. No giver.
     *
     * @param  array<string, mixed>  $data  box, paisa, counted_by (names), notes (note => how many), account_id, fund_id, words, day, one_yes, twice_yes, form_key
     *
     * @throws DonationException one_counter, box_twice
     */
    public static function box(Business $business, array $data, string $userId): MosqueDonation
    {
        return DB::transaction(function () use ($business, $data, $userId) {
            if (($done = self::before($business, $data['form_key'] ?? null)) !== null) {
                return $done;
            }

            // Two people who counted the same box write one after the other.
            DB::select('select pg_advisory_xact_lock(hashtext(?))', ['mosque.box:'.$business->getKey()]);
            $names = array_values($data['counted_by']);

            if (count($names) < (int) DonationSettings::get('counters_wanted') && ! ($data['one_yes'] ?? false)) {
                throw new DonationException('one_counter', [], 'one_yes');
            }

            $twice = self::rows($business)->where('kind', MosqueDonation::BOX)->whereRaw('lower(box) = lower(?)', [$data['box']])->whereHas('voucher', fn ($q) => $q->where('voucher_date', $data['day'])->where('status', Voucher::POSTED))->with('voucher')->first();

            if ($twice !== null && ! ($data['twice_yes'] ?? false)) {
                throw new DonationException('box_twice', ['box' => (string) $data['box'], 'number' => (string) $twice->voucher->number], 'twice_yes');
            }

            $fund = self::fund($business, MosqueDonation::BOX, null, $data['fund_id'] ?? null);

            return self::write($business, MosqueDonation::BOX, null, (int) $data['paisa'], (string) $data['account_id'], (string) $data['day'], $fund, null, $data['words'] ?? null,
                ['box' => $data['box'], 'counted_by' => $names, 'notes' => array_filter($data['notes'] ?? []) ?: null, 'form_key' => $data['form_key'] ?? null], $userId);
        });
    }

    /** One line of a collecting sheet; inside the transaction and the lock of Subscriptions. @internal */
    public static function fromSheet(Business $business, Party $party, int $paisa, string $accountId, string $day, ?string $fundId, string $sheetKey, string $rowKey, string $userId): MosqueDonation
    {
        return self::before($business, $rowKey) ?? self::write($business, MosqueDonation::SUBSCRIPTION, $party, $paisa, $accountId, $day, self::fund($business, MosqueDonation::SUBSCRIPTION, null, $fundId), null, null, ['sheet_key' => $sheetKey, 'form_key' => $rowKey], $userId);
    }

    /** Taken back, with the reason. */
    public static function reverse(MosqueDonation $donation, string $reason, string $userId): void
    {
        Vouchers::reverse($donation->voucher, $reason, $userId);
    }

    // ---------------------------------------------------------------- reading

    /** What was given in a time, by account of the books. @return array{gift: int, subscription: int, box: int, zakat: int} paisa */
    public static function figures(Business $business, string $from, string $until): array
    {
        $sums = DB::table('ledger_lines as l')->join('accounts as a', 'a.id', '=', 'l.account_id')->where('l.business_id', $business->getKey())->whereIn('a.code', ['4971', '4972', '4973', '4974'])
            // Closing a year empties the headings; that is nothing given back.
            ->where('l.is_closing', false)->whereBetween('l.entry_date', [$from, $until])->groupBy('a.code')->selectRaw('a.code, sum(l.credit) - sum(l.debit) as paisa')->pluck('paisa', 'code');

        return ['gift' => (int) ($sums['4971'] ?? 0), 'subscription' => (int) ($sums['4972'] ?? 0), 'box' => (int) ($sums['4973'] ?? 0), 'zakat' => (int) ($sums['4974'] ?? 0)];
    }

    /**
     * Who gave in a time, for a list that the committee may publish: ids and
     * no names, null for everybody who gave without a name or wanted none on
     * the paper. No boxes. Whether a name may be shown is the consent in
     * community_people, asked at the moment of showing.
     *
     * @return list<array{party_id: ?string, paisa: int, kind: string}> kind = gift, subscription or zakat; the largest first
     */
    public static function names(Business $business, string $from, string $until): array
    {
        $who = 'case when d.hide_name or coalesce(c.nameless, false) then null else l.party_id end';
        $kind = "case a.code when '4971' then 'gift' when '4972' then 'subscription' else 'zakat' end";

        return self::ledger($business, $from, $until)->whereIn('a.code', ['4971', '4972', '4974'])->leftJoin('community_people as c', 'c.party_id', '=', 'l.party_id')
            ->groupByRaw($who.', '.$kind)->selectRaw($who.' as party_id, '.$kind.' as kind, sum(l.credit) - sum(l.debit) as paisa')->havingRaw('sum(l.credit) - sum(l.debit) > 0')
            ->orderByRaw('sum(l.credit) - sum(l.debit) desc')->orderByRaw($who)->get()->map(fn ($r) => ['party_id' => $r->party_id === null ? null : (string) $r->party_id, 'paisa' => (int) $r->paisa, 'kind' => (string) $r->kind])->all();
    }

    /** Lines of the books that belong to a gift (l, with its account a and row d), also those that take it back. */
    public static function ledger(Business $business, ?string $from = null, ?string $until = null): Builder
    {
        return DB::table('ledger_lines as l')->join('ledger_entries as e', 'e.id', '=', 'l.entry_id')->join('accounts as a', 'a.id', '=', 'l.account_id')->join('mosque_donations as d', 'd.voucher_id', '=', 'e.voucher_id')
            ->where('l.business_id', $business->getKey())->when($from !== null, fn ($q) => $q->where('l.entry_date', '>=', $from))->when($until !== null, fn ($q) => $q->where('l.entry_date', '<=', $until));
    }

    /** All rows of a business, for the pages. */
    public static function rows(Business $business): \Illuminate\Database\Eloquent\Builder
    {
        return MosqueDonation::query()->withoutGlobalScope('business')->where('mosque_donations.business_id', $business->getKey());
    }

    /** Accounts money can come into: active, not hidden; cash first. @return array<string, string> */
    public static function accounts(Business $business): array
    {
        return Account::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->pickable()->where('is_payment_account', true)->orderBy('code')->get()->mapWithKeys(fn (Account $a) => [(string) $a->getKey() => $a->label()])->all();
    }

    /** Donors, and members for whoever may see them, by name. More than fit are found by searching. @return array<string, string> */
    public static function givers(Business $business, bool $members, string $words = '', bool $mobiles = false, ?string $keep = null): array
    {
        $out = [];

        foreach ($members ? [People::DONOR, People::MEMBER] : [People::DONOR] as $kind) {
            foreach (PeopleList::search(PeopleList::query($business, $kind), $kind, $words, $mobiles)->limit((int) DonationSettings::get('pick_max'))->get() as $party) {
                $out[(string) $party->getKey()] = $party->name.($party->village ? ' ('.$party->village.')' : '');
            }
        }

        asort($out);

        if ($keep !== null && ! isset($out[$keep]) && Str::isUuid($keep) && ($party = self::known($business, $keep, $members)) !== null) {
            $out = [$keep => (string) $party->name] + $out;
        }

        return $out;
    }

    /** Building projects money can be given for. @return array<string, string> */
    public static function projects(Business $business, ?string $keep = null): array
    {
        $class = 'App\\Modules\\MosqueCosts\\Support\\Projects';

        return class_exists($class) ? $class::options($business, $keep) : [];
    }

    /** The fund a kind would go to by itself; null = the general one. */
    public static function fundFor(Business $business, string $kind): ?Fund
    {
        $want = self::FUND_KINDS[$kind] ?? null;

        return $want === null ? null : Funds::active($business)->first(fn (Fund $f) => $f->kind === $want);
    }

    /** Somebody of the lists of now. */
    public static function known(Business $business, string $id, bool $members = true): ?Party
    {
        foreach ($members ? [People::DONOR, People::MEMBER] : [People::DONOR] as $kind) {
            if (($party = PeopleList::query($business, $kind)->where('parties.id', $id)->first()) !== null) {
                return $party;
            }
        }

        return null;
    }

    /**
     * Who gives: somebody of the lists, a new donor, or the one without a name.
     *
     * @param  array<string, mixed>  $data
     *
     * @throws DonationException who
     */
    public static function giver(Business $business, array $data, string $userId): Party
    {
        return match ($data['who'] ?? null) {
            'nameless' => People::anonymous($business),
            'new' => People::add($business, People::DONOR, array_intersect_key($data, array_flip(['name', 'mobile', 'village', 'same', 'again'])), $userId),
            default => (Str::isUuid($data['party_id'] ?? '') ? self::known($business, (string) $data['party_id']) : null) ?? throw new DonationException('who', [], 'party_id'),
        };
    }

    // ------------------------------------------------------------------ steps

    /** The same form a second time: what it wrote. Two at once wait here for each other. */
    private static function before(Business $business, ?string $key): ?MosqueDonation
    {
        if ($key === null) {
            return null;
        }

        DB::select('select pg_advisory_xact_lock(hashtext(?))', ['mosque.donation:'.$key]);

        return self::rows($business)->where('form_key', $key)->first();
    }

    private static function project(Business $business, ?string $id): ?string
    {
        if (blank($id)) {
            return null;
        }

        return array_key_exists((string) $id, self::projects($business)) ? (string) $id : throw new DonationException('project', [], 'operation_id');
    }

    /** What the form says; by itself the fund of the kind, then that of the project. @throws DonationException fund */
    private static function fund(Business $business, string $kind, ?string $project, ?string $given): ?Fund
    {
        if (blank($given)) {
            return null;
        }

        if ($given !== self::AUTO) {
            return (Str::isUuid($given) ? Funds::active($business)->firstWhere('id', $given) : null) ?? throw new DonationException('fund', [], 'fund_id');
        }

        $own = self::fundFor($business, $kind);

        if ($own === null && $project !== null) {
            $id = DB::table('mosque_projects')->where('business_id', $business->getKey())->where('id', $project)->value('fund_id');
            $own = $id === null ? null : Funds::active($business)->firstWhere('id', $id);
        }

        return $own;
    }

    /** In a business that is a club too (M51): what somebody gives from abroad is no gift of the country, on no page (batch 31). @throws DonationException abroad */
    public static function notAbroad(?Party $party): void
    {
        $party !== null && Foreign::isFrom($party) && throw new DonationException('abroad', ['name' => (string) $party->name], 'party_id');
    }

    /** @param array<string, mixed> $more columns of the row */
    private static function write(Business $business, string $kind, ?Party $party, int $paisa, string $accountId, string $day, ?Fund $fund, ?string $project, ?string $words, array $more, string $userId): MosqueDonation
    {
        self::notAbroad($party);
        SystemAccounts::ensure($business, MosqueDonation::ACCOUNTS[$kind]);
        $voucher = Vouchers::create($business, 'mosque_donation', [
            'voucher_date' => $day, 'party_id' => $party?->getKey(), 'operation_id' => $project, 'fund_id' => $fund?->getKey(), 'notes' => $words, 'meta' => ['kind' => $kind],
        ], [['line_kind' => VoucherLine::PAYMENT, 'account_id' => $accountId, 'amount_paisa' => $paisa]], $userId);

        $row = new MosqueDonation;
        $row->forceFill(['business_id' => $business->getKey(), 'voucher_id' => $voucher->getKey(), 'kind' => $kind, 'created_by' => $userId] + $more)->save();

        return $row->setRelation('voucher', $voucher);
    }

    /** The owner's account is deleted and the mosque closed with it: names of who counted and words about gifts go; the books stay. */
    public static function forget(string $userId): void
    {
        $closed = fn () => DB::table('businesses')->where('owner_id', $userId)->where('status', 'closed')->select('id');
        DB::table('mosque_things')->whereIn('business_id', $closed())->delete();
        DB::table('mosque_donations')->whereIn('business_id', $closed())->update(['counted_by' => null, 'kind_words' => null, 'updated_at' => now()]);
        DB::table('schedules')->whereIn('business_id', $closed())->where('schedule_type', DuePlans::SUBSCRIPTION)->delete();
    }

    /** @return Collection<int, MosqueDonation> the last gifts of one person, taken back or not */
    public static function of(Party $party, int $limit): Collection
    {
        return MosqueDonation::query()->withoutGlobalScope('business')->select('mosque_donations.*')->join('vouchers as v', 'v.id', '=', 'mosque_donations.voucher_id')
            ->where('v.party_id', $party->getKey())->orderByDesc('v.voucher_date')->orderByDesc('v.created_at')->limit($limit)->with('voucher.lines.account')->get();
    }
}
