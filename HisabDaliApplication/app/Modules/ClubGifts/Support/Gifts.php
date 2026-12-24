<?php

namespace App\Modules\ClubGifts\Support;

use App\Models\Account;
use App\Models\Business;
use App\Models\Voucher;
use App\Models\VoucherLine;
use App\Modules\ClubGifts\Models\ClubGift;
use App\Modules\ClubGifts\Models\ClubGrant;
use App\Modules\ClubPeople\Support\ClubException;
use App\Modules\ClubPeople\Support\ClubSettings;
use App\Modules\CommunityPeople\Support\CommunityException;
use App\Modules\CommunityPeople\Support\People;
use App\Modules\CommunityPeople\Support\PeopleList;
use App\Modules\CommunityWorks\Support\Works;
use App\Modules\Funds\Models\Fund;
use App\Modules\Funds\Support\Funds;
use App\Modules\Ledger\Support\PostingException;
use App\Modules\Ledger\Support\SystemAccounts;
use App\Modules\Parties\Models\Party;
use App\Modules\RegularDues\Support\DuePlans;
use App\Modules\Vouchers\Support\VoucherException;
use App\Modules\Vouchers\Support\Vouchers;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * M51.01, M51.02 The only writer of money given to a club: subscriptions,
 * admission fees, donations, grants, and grants from abroad (Support\Foreign
 * is asked for every one of them). Each is one voucher club_gift and one row
 * beside it. What came in is always read from the ledger, so an entry that is
 * taken back, from whatever page, counts no more.
 *
 * Who gave how much is private: it is shown under community.club.gift.view
 * only and stands in no notice and no line of the change log. Added by hand
 * (batch 31).
 */
final class Gifts
{
    /**
     * Money somebody gives. A form sent twice (form_key) writes it once.
     *
     * @param  array<string, mixed>  $data  kind; who (known, new, nameless), party_id or name, mobile, village, same, again; paisa, account_id, day, words, hide_name,
     *                                      operation_id (project), grant_id (giver and project follow from it), fund_id (a fund, '' = the general one; left out or "auto": that of the grant, else the usual one of the project; batch 32), approval_no, approval_on (from abroad), form_key, sheet_key
     *
     * @throws ClubException|CommunityException|VoucherException|PostingException
     */
    public static function take(Business $business, array $data, string $userId): ClubGift
    {
        return DB::transaction(function () use ($business, $data, $userId) {
            if (($done = self::before($business, $data['form_key'] ?? null)) !== null) {
                return $done;
            }

            $kind = (string) $data['kind'];
            isset(ClubGift::ACCOUNTS[$kind]) || throw new ClubException('kind', [], 'kind');
            // Shut is said before anything else is asked or written.
            $kind === ClubGift::FOREIGN && Foreign::assertOpen($business);
            $grant = self::grant($business, $data['grant_id'] ?? null, $kind);
            $party = $grant?->party ?? self::giver($business, $kind, $data, $userId);
            $project = self::project($business, $grant?->operation_id ?? $data['operation_id'] ?? null);
            $approval = $kind === ClubGift::FOREIGN ? ['approval_no' => $data['approval_no'] ?? null, 'approval_on' => $data['approval_on'] ?? null] : ['approval_no' => null, 'approval_on' => null];
            $fund = self::fund($business, $data['fund_id'] ?? 'auto', $grant, $project);
            Foreign::check($business, $kind, $party, ['project' => $project, 'account' => (string) $data['account_id'], 'day' => (string) $data['day']] + $approval);
            SystemAccounts::ensure($business, ClubGift::ACCOUNTS[$kind]);

            $voucher = Vouchers::create($business, 'club_gift', [
                'voucher_date' => $data['day'], 'party_id' => $party->getKey(), 'operation_id' => $project, 'fund_id' => $fund, 'notes' => $data['words'] ?? null, 'meta' => ['kind' => $kind] + array_filter($approval),
            ], [['line_kind' => VoucherLine::PAYMENT, 'account_id' => $data['account_id'], 'amount_paisa' => (int) $data['paisa']]], $userId);

            $row = new ClubGift;
            $row->forceFill([
                'business_id' => $business->getKey(), 'voucher_id' => $voucher->getKey(), 'kind' => $kind, 'grant_id' => $grant?->getKey(), 'hide_name' => ($data['who'] ?? null) === 'nameless' || ($data['hide_name'] ?? false),
                'form_key' => $data['form_key'] ?? null, 'sheet_key' => $data['sheet_key'] ?? null, 'created_by' => $userId,
            ] + ($kind === ClubGift::FOREIGN ? Foreign::columns($party, ...array_values($approval)) : []))->save();

            return $row->setRelation('voucher', $voucher);
        });
    }

    /** Taken back, with the reason. */
    public static function reverse(ClubGift $gift, string $reason, string $userId): void
    {
        Vouchers::reverse($gift->voucher, $reason, $userId);
    }

    // ---------------------------------------------------------------- reading

    /** What was given in a time, by kind. @return array<string, int> kind => paisa */
    public static function figures(Business $business, string $from, string $until): array
    {
        $sums = self::ledger($business, $from, $until)->where('a.is_payment_account', true)->groupBy('g.kind')->selectRaw('g.kind, sum(l.debit) - sum(l.credit) as paisa')->pluck('paisa', 'kind');

        return collect(ClubGift::ACCOUNTS)->map(fn ($code, string $kind) => (int) ($sums[$kind] ?? 0))->all();
    }

    /** Lines of the books that belong to a gift (l, with its account a and row g), also those that take it back. */
    public static function ledger(Business $business, ?string $from = null, ?string $until = null): QueryBuilder
    {
        return DB::table('ledger_lines as l')->join('ledger_entries as e', 'e.id', '=', 'l.entry_id')->join('accounts as a', 'a.id', '=', 'l.account_id')->join('club_gifts as g', 'g.voucher_id', '=', 'e.voucher_id')
            ->where('l.business_id', $business->getKey())->when($from !== null, fn ($q) => $q->where('l.entry_date', '>=', $from))->when($until !== null, fn ($q) => $q->where('l.entry_date', '<=', $until));
    }

    /** All rows of a business, for the pages. */
    public static function rows(Business $business): Builder
    {
        return ClubGift::query()->withoutGlobalScope('business')->where('club_gifts.business_id', $business->getKey());
    }

    /** Accounts money can come into: active, not hidden; cash first. @return array<string, string> */
    public static function accounts(Business $business): array
    {
        return Account::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->pickable()->where('is_payment_account', true)->orderBy('code')->get()->mapWithKeys(fn (Account $a) => [(string) $a->getKey() => $a->label()])->all();
    }

    /** Donors and members of now by name; more than fit are found by searching. $only 'abroad' or 'here' leaves the other donors out. @param list<string> $kinds @return array<string, string> */
    public static function givers(Business $business, array $kinds, string $words = '', bool $mobiles = false, ?string $keep = null, ?string $only = null): array
    {
        $out = [];
        $abroad = '(community_people.donor_from is not null or community_people.donor_country is not null)';

        foreach ($kinds as $kind) {
            $query = PeopleList::search(PeopleList::query($business, $kind), $kind, $words, $mobiles)->when($only !== null, fn (Builder $q) => $q->whereRaw($only === 'abroad' ? $abroad : 'not coalesce('.$abroad.', false)'));

            foreach ($query->limit((int) ClubSettings::get('pick_max'))->get() as $party) {
                $out[(string) $party->getKey()] = $party->name.($party->village ? ' ('.$party->village.')' : '');
            }
        }

        asort($out);

        if ($keep !== null && ! isset($out[$keep]) && ($party = self::known($business, $keep, $kinds)) !== null && ($only === null || Foreign::isFrom($party) === ($only === 'abroad'))) {
            $out = [$keep => (string) $party->name] + $out;
        }

        return $out;
    }

    /** Somebody of the lists of now. @param list<string> $kinds */
    public static function known(Business $business, string $id, array $kinds = People::KINDS): ?Party
    {
        foreach (Str::isUuid($id) ? $kinds : [] as $kind) {
            if (($party = PeopleList::query($business, $kind)->where('parties.id', $id)->first()) !== null) {
                return $party;
            }
        }

        return null;
    }

    /** @return Collection<int, ClubGift> the last entries of one person, taken back or not */
    public static function of(Party $party, int $limit, ?string $kind = null): Collection
    {
        return ClubGift::query()->withoutGlobalScope('business')->select('club_gifts.*')->join('vouchers as v', 'v.id', '=', 'club_gifts.voucher_id')->where('v.party_id', $party->getKey())
            ->when($kind !== null, fn (Builder $q) => $q->where('club_gifts.kind', $kind))->orderByDesc('v.voucher_date')->orderByDesc('v.created_at')->limit($limit)->with('voucher.lines.account')->get();
    }

    /** The owner's account is deleted and the club closed with it: gifts in kind, words about grants and agreed subscriptions go; the books stay, with the country and approval of money from abroad. */
    public static function forget(string $userId): void
    {
        $closed = fn () => DB::table('businesses')->where('owner_id', $userId)->where('status', 'closed')->select('id');
        DB::table('club_things')->whereIn('business_id', $closed())->delete();
        DB::table('club_grants')->whereIn('business_id', $closed())->update(['name' => '-', 'purpose' => '-', 'note' => null, 'state_words' => null, 'updated_at' => now()]);
        // M51.04 (batch 32): what a fund was for and who gave it.
        DB::table('funds')->whereIn('business_id', $closed())->where('kind', Fund::PURPOSE)->update(['name' => DB::raw("'-' || sort"), 'what_for' => null, 'donor_id' => null, 'note' => null, 'updated_at' => now()]);
        DB::table('schedules')->whereIn('business_id', $closed())->where('schedule_type', DuePlans::SUBSCRIPTION)->delete();
    }

    // ------------------------------------------------------------------ steps

    /** The same form a second time: what it wrote. Two at once wait here for each other. */
    private static function before(Business $business, ?string $key): ?ClubGift
    {
        if ($key === null) {
            return null;
        }

        DB::select('select pg_advisory_xact_lock(hashtext(?))', ['club.gift:'.$key]);

        return self::rows($business)->where('form_key', $key)->first();
    }

    /**
     * Who gives. A subscription and an admission fee are a member's, and only
     * a plain donation can be without a name.
     *
     * @param  array<string, mixed>  $data
     *
     * @throws ClubException|CommunityException who, name_needed, member_only, no_plan
     */
    private static function giver(Business $business, string $kind, array $data, string $userId): Party
    {
        $who = $data['who'] ?? 'known';

        if (in_array($kind, [ClubGift::SUBSCRIPTION, ClubGift::ADMISSION], true)) {
            $member = $who === 'known' ? self::known($business, (string) ($data['party_id'] ?? ''), [People::MEMBER]) : null;
            // Whoever has left may still pay what was open.
            $member ??= $who === 'known' && $kind === ClubGift::SUBSCRIPTION ? self::former($business, (string) ($data['party_id'] ?? '')) : null;
            $member ?? throw new ClubException('member_only', [], $who === 'known' ? 'party_id' : 'who');
            $kind === ClubGift::SUBSCRIPTION && DuePlans::of($business, DuePlans::SUBSCRIPTION, [(string) $member->getKey()])->isEmpty() && throw new ClubException('no_plan', ['name' => (string) $member->name], 'kind');

            return $member;
        }

        if ($who === 'nameless') {
            return $kind === ClubGift::DONATION ? People::anonymous($business) : throw new ClubException('name_needed', [], 'who');
        }

        if ($who === 'new') {
            return People::add($business, People::DONOR, array_intersect_key($data, array_flip(['name', 'mobile', 'village', 'same', 'again'])), $userId);
        }

        return self::known($business, (string) ($data['party_id'] ?? '')) ?? throw new ClubException('who', [], 'party_id');
    }

    private static function former(Business $business, string $id): ?Party
    {
        return Str::isUuid($id) ? PeopleList::query($business, People::MEMBER, true)->where('parties.id', $id)->first() : null;
    }

    /** @throws ClubException project */
    private static function project(Business $business, ?string $id): ?string
    {
        return blank($id) ? null : (Works::takes($business, Works::PROGRAM, (string) $id) ? (string) $id : throw new ClubException('project', [], 'operation_id'));
    }

    /**
     * M51.04 The fund the money stands on from the start (null = the general
     * one): the one that was chosen, or that of the terms or of the project.
     * Batch 32.
     *
     * @throws ClubException fund
     */
    private static function fund(Business $business, string $asked, ?ClubGrant $grant, ?string $project): ?string
    {
        $funds = Funds::active($business)->keyBy(fn (Fund $f) => (string) $f->getKey());

        if ($asked === 'auto') {
            $usual = (string) ($grant?->fund_id ?? ($project === null ? null : Works::query($business, Works::PROGRAM)->whereKey($project)->value('fund_id')));

            return $funds->has($usual) ? $usual : null;
        }

        return $asked === '' ? null : ($funds->has($asked) ? $asked : throw new ClubException('fund', [], 'fund_id'));
    }

    /** The terms this money belongs to; only while they run. @throws ClubException grant, grant_kind */
    private static function grant(Business $business, ?string $id, string $kind): ?ClubGrant
    {
        if (blank($id)) {
            return null;
        }

        in_array($kind, [ClubGift::GRANT, ClubGift::FOREIGN], true) || throw new ClubException('grant_kind', [], 'kind');

        // A payment and the end of the grant wait for each other.
        return (Str::isUuid($id) ? Grants::query($business)->whereKey($id)->where('state', ClubGrant::OPEN)->with('party')->sharedLock()->first() : null) ?? throw new ClubException('grant', [], 'grant_id');
    }

    /** Is the voucher of this gift still in the books? For queries. */
    public static function posted(Builder $query): Builder
    {
        return $query->whereHas('voucher', fn ($q) => $q->where('status', Voucher::POSTED));
    }
}
