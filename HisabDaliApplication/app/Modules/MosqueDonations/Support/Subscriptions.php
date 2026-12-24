<?php

namespace App\Modules\MosqueDonations\Support;

use App\Models\Business;
use App\Models\Schedule;
use App\Modules\CommunityPeople\Models\CommunityPerson;
use App\Modules\CommunityPeople\Support\CommunityException;
use App\Modules\CoreReports\Support\Fmt;
use App\Modules\Ledger\Support\Money;
use App\Modules\Ledger\Support\PostingException;
use App\Modules\MosqueDonations\Models\MosqueDonation;
use App\Modules\Parties\Models\Party;
use App\Modules\RegularDues\Support\DuePlans;
use App\Modules\RegularDues\Support\DuesException;
use App\Modules\Vouchers\Support\VoucherException;
use App\Modules\Vouchers\Support\Vouchers;
use App\Support\Audit\Audit;
use App\Support\BanglaInput;
use App\Support\Display;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Ramsey\Uuid\Uuid;

/**
 * M48.02 Regular subscriptions: what somebody said they would give every
 * week, month or year (RegularDues\Support\DuePlans), and what came of it,
 * read from the ledger (4972 of that party). Giving is voluntary: a month
 * without money "has not come yet", nobody owes it and nobody is told. The
 * change log holds that something changed, never how much. Added by hand
 * (batch 30).
 */
final class Subscriptions
{
    /**
     * Everybody with a subscription, by number and name.
     *
     * @param  list<string>|null  $only  party ids
     * @return Collection<string, array{party: Party, person: ?CommunityPerson, plans: Collection<int, Schedule>, now: ?Schedule, state: array<string, mixed>}>
     */
    public static function rows(Business $business, ?array $only = null): Collection
    {
        $today = DonationSettings::today();
        $plans = DuePlans::of($business, DuePlans::SUBSCRIPTION, $only)->groupBy(fn (Schedule $s) => (string) $s->party_id);
        $ids = $plans->keys()->all();
        $parties = Party::query()->withoutGlobalScope('business')->whereIn('id', $ids)->get()->keyBy(fn (Party $p) => (string) $p->getKey());
        $people = CommunityPerson::query()->withoutGlobalScope('business')->whereIn('party_id', $ids)->get()->keyBy(fn (CommunityPerson $c) => (string) $c->party_id);
        $paid = self::paid($business, $ids);

        return $plans->filter(fn ($p, $id) => $parties->has((string) $id))->map(fn (Collection $own, $id) => [
            'party' => $parties[(string) $id], 'person' => $people->get((string) $id), 'plans' => $own, 'now' => DuePlans::now($own, $today), 'state' => DuePlans::state($own, $paid[(string) $id] ?? 0, $today),
        ])->sortBy(fn (array $r) => [$r['person']?->number ?? PHP_INT_MAX, (string) $r['party']->name])->collect();
    }

    /** One person; null when nothing was ever agreed. @return array<string, mixed>|null */
    public static function one(Business $business, Party $party): ?array
    {
        return self::rows($business, [(string) $party->getKey()])->first();
    }

    /** Still giving, or something of before has not come. */
    public static function open(array $row): bool
    {
        return $row['now'] !== null || $row['state']['owed'] > 0;
    }

    /**
     * By name, area, number, or the last digits of the mobile for whoever may see it.
     *
     * @param  Collection<string, array<string, mixed>>  $rows
     * @return Collection<string, array<string, mixed>>
     */
    public static function search(Collection $rows, string $words, bool $mobiles): Collection
    {
        $needle = mb_strtolower(trim($words));

        if ($needle === '') {
            return $rows;
        }

        $digits = (string) preg_replace('/[\s\-+]+/', '', (string) BanglaInput::digits($needle));
        $tail = strlen($digits) >= 3 && ctype_digit($digits) ? (string) preg_replace('/^(?:88)?0(?=1\d{9}$)/', '', $digits) : '';

        return $rows->filter(fn (array $r) => str_contains(mb_strtolower((string) $r['party']->name), $needle) || str_contains(mb_strtolower((string) $r['party']->village), $needle)
            || (ctype_digit($digits) && strlen($digits) <= 6 && $r['person']?->number === (int) $digits) || ($mobiles && $tail !== '' && str_ends_with((string) $r['party']->mobile, $tail)));
    }

    /** What came from each person, from the books. @param list<string> $partyIds @return array<string, int> */
    public static function paid(Business $business, array $partyIds): array
    {
        return $partyIds === [] ? [] : DB::table('ledger_lines as l')->join('accounts as a', 'a.id', '=', 'l.account_id')->where('l.business_id', $business->getKey())->where('a.code', MosqueDonation::ACCOUNTS[MosqueDonation::SUBSCRIPTION])
            ->where('l.is_closing', false)->whereIn('l.party_id', $partyIds)->groupBy('l.party_id')->selectRaw('l.party_id, sum(l.credit) - sum(l.debit) as paisa')->pluck('paisa', 'party_id')->map(fn ($p) => (int) $p)->all();
    }

    /** What is proposed for one row of the sheet: what has not come yet, else the next time. */
    public static function proposed(array $row): int
    {
        return $row['state']['owed'] > 0 ? $row['state']['owed'] : (int) ($row['state']['next']['left'] ?? 0);
    }

    /**
     * Somebody begins to give regularly.
     *
     * @param  array<string, mixed>  $data  who, party_id or name ...; paisa, freq, from, opening_paisa
     *
     * @throws DuesException|DonationException|CommunityException
     */
    public static function start(Business $business, array $data, string $userId): Party
    {
        ($data['who'] ?? null) === 'nameless' && throw new DonationException('subscription_name', [], 'who');

        return DB::transaction(function () use ($business, $data, $userId) {
            $party = Donations::giver($business, $data, $userId);
            DuePlans::start($business, DuePlans::SUBSCRIPTION, $party, (int) $data['paisa'], (string) $data['freq'], (string) $data['from'], $userId, ['opening_paisa' => (int) ($data['opening_paisa'] ?? 0)]);
            self::log('started', $party);

            return $party;
        });
    }

    /** Another sum or rhythm from a day on. @throws DuesException */
    public static function change(Schedule $plan, Party $party, int $paisa, string $freq, string $from, string $userId): Schedule
    {
        return DB::transaction(function () use ($plan, $party, $paisa, $freq, $from, $userId) {
            $new = DuePlans::change($plan, $paisa, $from, $userId, $freq);
            self::log('changed', $party, ['from' => $new->starts_on->toDateString()]);

            return $new;
        });
    }

    /** No more after a day. @throws DuesException */
    public static function stop(Schedule $plan, Party $party, string $lastDay): void
    {
        DB::transaction(function () use ($plan, $party, $lastDay) {
            DuePlans::stop($plan, $lastDay);
            self::log('stopped', $party, ['last_day' => $lastDay]);
        });
    }

    /** One month is let off with a reason, or asked for again (null). @throws DonationException|DuesException day */
    public static function letOff(Business $business, Party $party, string $day, ?string $why): void
    {
        DB::transaction(function () use ($business, $party, $day, $why) {
            $plans = DuePlans::of($business, DuePlans::SUBSCRIPTION, [(string) $party->getKey()]);
            $row = collect(DuePlans::days($plans, max($day, DonationSettings::today())))->first(fn (array $r) => $r['day'] === $day && ! $r['opening']) ?? throw new DonationException('day', [], 'day');
            DuePlans::letOff($plans->firstWhere('id', $row['plan']), $day, $why);
            self::log($why === null ? 'let_off_back' : 'let_off', $party, ['day' => $day]);
        });
    }

    /**
     * The collecting sheet: one voucher for each person with a sum, one
     * account, one day. A row whose money changed since the sheet was opened
     * (somebody else wrote it down) is not written, the others are. The same
     * sheet sent twice writes each row once.
     *
     * @param  array<string, array{paisa: int, seen: int}>  $rows  by party id; seen = what had come from this person when the sheet was opened
     * @return array{saved: list<MosqueDonation>, errors: array<string, string>}
     */
    public static function collect(Business $business, array $rows, string $accountId, string $day, ?string $fundId, string $sheetKey, string $userId): array
    {
        $out = ['saved' => [], 'errors' => []];
        $parties = Party::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->whereIn('id', array_keys($rows))->get()->keyBy(fn (Party $p) => (string) $p->getKey());
        $have = DuePlans::of($business, DuePlans::SUBSCRIPTION, $parties->keys()->all())->pluck('party_id')->map(fn ($id) => (string) $id)->flip();

        foreach ($rows as $id => $row) {
            $party = isset($have[(string) $id]) ? $parties->get((string) $id) : null;

            if ($party === null) {
                $out['errors'][(string) $id] = (string) __('mosque_donations.errors.no_plan_row');

                continue;
            }

            try {
                $out['saved'][] = DB::transaction(function () use ($business, $party, $row, $accountId, $day, $fundId, $sheetKey, $userId) {
                    DuePlans::lock($business, $party, DuePlans::SUBSCRIPTION);
                    $key = Uuid::uuid5($sheetKey, (string) $party->getKey())->toString();
                    $again = Donations::rows($business)->where('form_key', $key)->exists();

                    if (! $again && (self::paid($business, [(string) $party->getKey()])[(string) $party->getKey()] ?? 0) !== $row['seen']) {
                        throw new DonationException('changed_meanwhile');
                    }

                    return Donations::fromSheet($business, $party, $row['paisa'], $accountId, $day, $fundId, $sheetKey, $key, $userId);
                });
            } catch (DonationException $e) {
                $out['errors'][(string) $id] = $e->userMessage();
            } catch (VoucherException|PostingException $e) {
                $out['errors'][(string) $id] = (string) Vouchers::message($e);
            }
        }

        return $out;
    }

    // ------------------------------------------------------------------ words

    /** "ডিসেম্বর ২০২৬" for a month, the day for a week, the year for a year. */
    public static function dayLabel(string $day, string $freq): string
    {
        return match ($freq) {
            'monthly' => Fmt::month(substr($day, 0, 7)), 'yearly' => Display::digits(substr($day, 0, 4)), default => Fmt::date($day)
        };
    }

    /** "প্রতি মাসে ৳২০০". */
    public static function rate(Schedule $plan): string
    {
        return (string) __('mosque_donations.subs.rate.'.DuePlans::freq($plan), ['sum' => Money::show((int) $plan->amount_paisa)]);
    }

    /** Until when it has come: "নভেম্বর ২০২৬ পর্যন্ত এসেছে", or that nothing came yet. @param array<string, mixed> $row */
    public static function until(array $row): string
    {
        $day = $row['state']['paid_until'];

        return $day === null ? (string) __('mosque_donations.subs.none_yet') : (string) __('mosque_donations.subs.until', ['day' => self::dayLabel($day, self::freqOf($row, $day))]);
    }

    /** What has not come yet, in short: "নভেম্বর ২০২৬, ডিসেম্বর ২০২৬" (at most three, then how many more). @param array<string, mixed> $row */
    public static function missing(array $row): string
    {
        $all = array_map(fn (array $d) => $d['opening'] ? (string) __('mosque_donations.subs.before') : self::dayLabel($d['day'], self::freqOf($row, $d['day'])), $row['state']['unpaid']);

        return implode(', ', array_slice($all, 0, 3)).(count($all) > 3 ? ' '.__('mosque_donations.subs.more', ['n' => Display::number(count($all) - 3)]) : '');
    }

    /** A kind text to copy; nothing is sent. No sum that is "due", and no pressing. @param array<string, mixed> $row */
    public static function reminder(Business $business, array $row): string
    {
        return (string) __($row['state']['unpaid'] === [] ? 'mosque_donations.subs.thanks_text' : 'mosque_donations.subs.reminder_text', ['mosque' => (string) $business->name, 'name' => (string) $row['party']->name, 'months' => self::missing($row)]);
    }

    /** The rhythm that counted on a day. @param array<string, mixed> $row */
    private static function freqOf(array $row, string $day): string
    {
        $plan = $row['plans']->last(fn (Schedule $s) => $s->starts_on->toDateString() <= $day) ?? $row['plans']->first();

        return DuePlans::freq($plan);
    }

    /** The first day proposed for a new subscription: the first of this month. */
    public static function firstDay(): string
    {
        return CarbonImmutable::parse(DonationSettings::today())->startOfMonth()->toDateString();
    }

    /** @param array<string, mixed> $meta */
    private static function log(string $what, Party $party, array $meta = []): void
    {
        Audit::record('community.mosque.subscription.'.$what, $party, summary: __('mosque_donations.audit.subs.'.$what, ['name' => $party->name], 'bn'), meta: $meta, business: (string) $party->business_id);
    }
}
