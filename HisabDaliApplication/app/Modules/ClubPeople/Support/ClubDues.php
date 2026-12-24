<?php

namespace App\Modules\ClubPeople\Support;

use App\Models\Business;
use App\Models\Schedule;
use App\Modules\ClubGifts\Models\ClubGift;
use App\Modules\ClubGifts\Support\Gifts;
use App\Modules\CommunityPeople\Support\People;
use App\Modules\CommunityPeople\Support\PeopleList;
use App\Modules\Ledger\Support\PostingException;
use App\Modules\MosqueDonations\Support\Subscriptions;
use App\Modules\Parties\Models\Party;
use App\Modules\RegularDues\Support\DuePlans;
use App\Modules\RegularDues\Support\DuesException;
use App\Modules\Vouchers\Support\VoucherException;
use App\Modules\Vouchers\Support\Vouchers;
use App\Support\Audit\Audit;
use App\Support\Display;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Ramsey\Uuid\Uuid;

/**
 * M51.01 The monthly or yearly subscription of the members of a club: an
 * agreement (RegularDues\Support\DuePlans) and the money of 4972 of that
 * member. Lists, states and their words are read by
 * MosqueDonations\Support\Subscriptions, which only looks at the books; here
 * is what a club does otherwise: many members get it in one press, a life
 * member gives none, and whoever leaves owes nothing after the last day. The
 * change log holds that something changed, never how much. Added by hand
 * (batch 31).
 */
final class ClubDues
{
    /** Members with a subscription, by number and name. @param list<string>|null $only @return Collection<string, array<string, mixed>> as Subscriptions::rows() */
    public static function rows(Business $business, ?array $only = null): Collection
    {
        return Subscriptions::rows($business, $only);
    }

    /** @return array<string, mixed>|null */
    public static function one(Business $business, Party $party): ?array
    {
        return self::rows($business, [(string) $party->getKey()])->first();
    }

    /**
     * The same sum for one or many members from a day on. Who has one already
     * gets the new sum from the first due day on or after it.
     *
     * @param  list<string>  $ids  party ids
     * @return array{new: int, changed: int}
     *
     * @throws ClubException|DuesException nobody, not_member, life
     */
    public static function set(Business $business, array $ids, int $paisa, string $freq, string $from, string $userId): array
    {
        $ids = array_values(array_unique($ids));
        $ids === [] && throw new ClubException('nobody', [], 'members', 'club_people');

        return DB::transaction(function () use ($business, $ids, $paisa, $freq, $from, $userId) {
            $parties = PeopleList::query($business, People::MEMBER)->whereIn('parties.id', $ids)->addSelect('community_people.member_kind as kind_of_member')->get();
            $parties->count() === count($ids) || throw new ClubException('not_member', [], 'members', 'club_people');
            $life = $parties->first(fn (Party $p) => $p->getAttribute('kind_of_member') === ClubSettings::LIFE);
            $life === null || throw new ClubException('life', ['name' => (string) $life->name], 'members', 'club_people');
            $out = ['new' => 0, 'changed' => 0];

            // Always in the same order, so two presses at once wait for each other and do not lock crosswise.
            foreach ($parties->sortBy(fn (Party $p) => (string) $p->getKey()) as $party) {
                DuePlans::lock($business, $party, DuePlans::SUBSCRIPTION);
                $plan = DuePlans::now(DuePlans::of($business, DuePlans::SUBSCRIPTION, [(string) $party->getKey()]), $from);

                if ($plan === null) {
                    DuePlans::start($business, DuePlans::SUBSCRIPTION, $party, $paisa, $freq, $from, $userId);
                    $out['new']++;
                    self::log('started', $party);
                } elseif ((int) $plan->amount_paisa !== $paisa || DuePlans::freq($plan) !== $freq) {
                    DuePlans::change($plan, $paisa, $from, $userId, $freq);
                    $out['changed']++;
                    self::log('changed', $party, ['from' => $from]);
                }
            }

            return $out;
        });
    }

    /** What was not paid from before HisabDali; 0 = nothing. @throws ClubException no_plan */
    public static function opening(Business $business, Party $party, int $paisa): void
    {
        DB::transaction(function () use ($business, $party, $paisa) {
            $first = DuePlans::of($business, DuePlans::SUBSCRIPTION, [(string) $party->getKey()])->first() ?? throw new ClubException('no_plan', ['name' => (string) $party->name], 'opening', 'club_people');
            DuePlans::opening($first, $paisa);
            self::log('opening', $party);
        });
    }

    /** No more after a day. @throws DuesException ended */
    public static function stop(Business $business, Party $party, string $lastDay): void
    {
        DB::transaction(function () use ($business, $party, $lastDay) {
            $plan = DuePlans::now(DuePlans::of($business, DuePlans::SUBSCRIPTION, [(string) $party->getKey()]), $lastDay) ?? throw new DuesException('ended', [], 'last_day');
            DuePlans::stop($plan, $lastDay);
            self::log('stopped', $party, ['last_day' => $lastDay]);
        });
    }

    /** The member has left: nothing is asked for after the last day; what was open until then stays written. */
    public static function left(Business $business, Party $party, string $lastDay): void
    {
        DB::transaction(function () use ($business, $party, $lastDay) {
            $open = DuePlans::of($business, DuePlans::SUBSCRIPTION, [(string) $party->getKey()])->filter(fn (Schedule $s) => $s->ends_on === null || $s->ends_on->toDateString() > $lastDay);
            $open->each(fn (Schedule $s) => DuePlans::stop($s, $lastDay));
            $open->isEmpty() || self::log('stopped', $party, ['last_day' => $lastDay]);
        });
    }

    /** One month or year is let off with a reason, or asked for again (null). @throws ClubException|DuesException day */
    public static function letOff(Business $business, Party $party, string $day, ?string $why): void
    {
        DB::transaction(function () use ($business, $party, $day, $why) {
            $plans = DuePlans::of($business, DuePlans::SUBSCRIPTION, [(string) $party->getKey()]);
            $row = collect(DuePlans::days($plans, max($day, ClubSettings::today())))->first(fn (array $r) => $r['day'] === $day && ! $r['opening']) ?? throw new ClubException('day', [], 'due_day', 'club_people');
            DuePlans::letOff($plans->firstWhere('id', $row['plan']), $day, $why);
            self::log($why === null ? 'let_off_back' : 'let_off', $party, ['day' => $day]);
        });
    }

    /**
     * The collecting sheet: one voucher for each member with a sum, one
     * account, one day. A row whose money changed since the sheet was opened
     * is not written, the others are. The same sheet sent twice writes each
     * row once.
     *
     * @param  array<string, array{paisa: int, seen: int}>  $rows  by party id; seen = what this member had paid when the sheet was opened
     * @return array{saved: list<ClubGift>, errors: array<string, string>}
     */
    public static function collect(Business $business, array $rows, string $accountId, string $day, string $sheetKey, string $userId, ?string $fundId = null): array
    {
        $out = ['saved' => [], 'errors' => []];
        $parties = Party::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->whereIn('id', array_keys($rows))->get()->keyBy(fn (Party $p) => (string) $p->getKey());

        foreach ($rows as $id => $row) {
            $party = $parties->get((string) $id);

            try {
                $party ?? throw new ClubException('no_plan_row', [], 'form', 'club_people');
                $out['saved'][] = DB::transaction(function () use ($business, $party, $row, $accountId, $day, $sheetKey, $userId, $fundId) {
                    DuePlans::lock($business, $party, DuePlans::SUBSCRIPTION);
                    $id = (string) $party->getKey();
                    $key = Uuid::uuid5($sheetKey, $id)->toString();

                    if (! Gifts::rows($business)->where('form_key', $key)->exists() && (Subscriptions::paid($business, [$id])[$id] ?? 0) !== $row['seen']) {
                        throw new ClubException('changed_meanwhile', [], 'form', 'club_people');
                    }

                    return Gifts::take($business, ['kind' => ClubGift::SUBSCRIPTION, 'who' => 'known', 'party_id' => $id, 'paisa' => $row['paisa'], 'account_id' => $accountId, 'fund_id' => (string) $fundId, 'day' => $day, 'form_key' => $key, 'sheet_key' => $sheetKey], $userId);
                });
            } catch (ClubException $e) {
                $out['errors'][(string) $id] = $e->userMessage();
            } catch (VoucherException|PostingException $e) {
                $out['errors'][(string) $id] = (string) Vouchers::message($e);
            }
        }

        return $out;
    }

    /** A kind text to copy; nothing is sent. @param array<string, mixed> $row */
    public static function reminder(Business $business, array $row): string
    {
        return (string) __($row['state']['unpaid'] === [] ? 'club_people.dues.thanks_text' : 'club_people.dues.reminder_text', ['club' => (string) $business->name, 'name' => (string) $row['party']->name, 'months' => Subscriptions::missing($row)]);
    }

    /** Members of now for the page where the sum is set: who has none first, no life members. @return Collection<int, Party> with now_plan (?Schedule) */
    public static function forSetting(Business $business, string $words, bool $mobiles): Collection
    {
        $today = ClubSettings::today();
        $members = PeopleList::search(PeopleList::query($business, People::MEMBER), People::MEMBER, $words, $mobiles)->whereRaw("coalesce(community_people.member_kind, '') <> ?", [ClubSettings::LIFE])->addSelect('community_people.number as member_number')->limit((int) ClubSettings::get('pick_max'))->get();
        $plans = DuePlans::of($business, DuePlans::SUBSCRIPTION, $members->map(fn (Party $p) => (string) $p->getKey())->all())->groupBy(fn (Schedule $s) => (string) $s->party_id);

        return $members->each(fn (Party $p) => $p->setRelation('now_plan', DuePlans::now($plans->get((string) $p->getKey(), collect()), $today)))->sortBy(fn (Party $p) => $p->getRelation('now_plan') === null ? 0 : 1)->values();
    }

    /** Members of now without a subscription, life members left out. */
    public static function without(Business $business): int
    {
        return PeopleList::query($business, People::MEMBER)->reorder()->whereRaw("coalesce(community_people.member_kind, '') <> ?", [ClubSettings::LIFE])
            ->whereNotExists(fn ($q) => $q->from('schedules')->whereColumn('schedules.party_id', 'parties.id')->where('schedule_type', DuePlans::SUBSCRIPTION)->where('schedules.status', '!=', Schedule::CANCELLED)
                ->where(fn ($w) => $w->whereNull('schedules.ends_on')->orWhere('schedules.ends_on', '>=', ClubSettings::today()))->selectRaw('1'))->count();
    }

    /** @param array<string, mixed> $meta */
    private static function log(string $what, Party $party, array $meta = []): void
    {
        Audit::record('community.club.subscription.'.$what, $party, summary: __('club_people.audit.dues.'.$what, ['name' => $party->name], 'bn'), meta: $meta, business: (string) $party->business_id);
    }

    /** "১২ জন". */
    public static function people(int $n): string
    {
        return (string) __('community_people.count', ['n' => Display::number($n)]);
    }
}
