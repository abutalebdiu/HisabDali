<?php

namespace App\Modules\MarketPrices\Support;

use App\Models\Membership;
use App\Models\User;
use App\Modules\Ledger\Support\Money;
use App\Modules\MarketPrices\Models\MarketPrice;
use App\Modules\MarketPrices\Models\PriceMarket;
use App\Modules\MarketPrices\Models\PriceReporter;
use App\Modules\MarketPrices\Models\PriceSubject;
use App\Support\Audit\Audit;
use App\Support\Display;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * M29.01 The only writer of market_prices.
 *
 *  - put(): a price of the office (admin's sheet, a file, a service). It is
 *    checked from the start; another one for the same market, thing, kind and
 *    day takes the place of the old one, which stays in the table.
 *  - tell(): a price told by somebody with an account. It counts at once,
 *    marked as told by people, unless it waits: the first of its kind, far
 *    from the usual, or told by somebody whose reports were often refused.
 *  - approve(), refuse(), correct(): what the admin does with one.
 *  - Three people (setting) who agree make their prices checked.
 *
 * Locks: the person (advisory), then the market row, then the prices.
 * Added by hand (batch 25).
 */
final class Prices
{
    /** Most that can be typed for one unit: ৳1 crore (cattle). */
    public const MOST_PAISA = 1_000_000_000;

    /**
     * A price of the office. The same sums again change nothing.
     *
     * @param  string  $kind  wholesale, farm or retail
     * @param  string  $day  Y-m-d, not after today
     * @param  int  $low  paisa for one $unit; $high the same or more
     * @param  string|null  $unit  null = the unit of the subject
     * @param  string  $source  admin, file or service
     */
    public static function put(PriceMarket $market, PriceSubject $subject, string $kind, string $day, int $low, ?int $high = null, ?string $unit = null, string $source = 'admin', ?User $by = null, ?string $grade = null, ?string $note = null, ?string $fileId = null): MarketPrice
    {
        return DB::transaction(function () use ($market, $subject, $kind, $day, $low, $high, $unit, $source, $by, $grade, $note, $fileId) {
            $market = self::locked($market);
            $row = self::row($market, $subject, $kind, $day, $low, $high, $unit, $grade, $note);
            $old = self::office($row)->lockForUpdate()->first();

            if ($old !== null && $old->low_milli === $row['low_milli'] && $old->high_milli === $row['high_milli'] && $old->unit === $row['unit'] && ($note === null || $old->note === $row['note'])) {
                return $old;
            }

            return self::write($row + ['source' => $source, 'state' => MarketPrice::CHECKED, 'user_id' => $by?->getKey(), 'checked_by' => $by?->getKey(), 'checked_at' => now(), 'price_file_id' => $fileId], array_filter([$old]));
        });
    }

    /** The standing price of the office for a day (or the newest before it), by subject id. @return Collection<string, MarketPrice> */
    public static function latest(PriceMarket $market, string $kind, string $day, bool $before = false): Collection
    {
        return MarketPrice::query()->counting()->where('price_market_id', $market->getKey())->where('kind', $kind)->where('grade', '')->where('state', MarketPrice::CHECKED)
            ->when($before, fn ($q) => $q->where('day', '<', $day)->where('day', '>=', Carbon::parse($day)->subDays((int) PriceSettings::get('lookback_days'))->toDateString()))
            ->when(! $before, fn ($q) => $q->where('day', $day)->whereIn('source', MarketPrice::OFFICE))
            ->orderBy('day')->orderBy('created_at')->get()->keyBy('price_subject_id');
    }

    /** What somebody saw or sold at. */
    public static function tell(User $user, PriceMarket $market, PriceSubject $subject, string $kind, string $day, int $low, ?int $high = null, ?string $unit = null, ?string $grade = null, ?string $note = null, ?string $formKey = null): MarketPrice
    {
        return DB::transaction(function () use ($user, $market, $subject, $kind, $day, $low, $high, $unit, $grade, $note, $formKey) {
            DB::select('select pg_advisory_xact_lock(hashtextextended(?, 0))', ['market_prices:'.$user->getKey()]);

            if ($formKey !== null && ($done = MarketPrice::query()->where('form_key', $formKey)->where('user_id', $user->getKey())->first()) !== null) {
                return $done;
            }

            if (! PriceSettings::get('reports_on')) {
                throw new PriceException('reports_off');
            }

            if (self::toldToday($user) >= PriceSettings::get('daily_max')) {
                throw new PriceException('too_many', ['max' => Display::number(PriceSettings::get('daily_max'))]);
            }

            if ($day < Carbon::parse(PriceBook::today())->subDays(PriceSettings::get('back_days'))->toDateString()) {
                throw new PriceException('too_old', ['days' => Display::number(PriceSettings::get('back_days'))], 'day');
            }

            $market = self::locked($market);
            $row = self::row($market, $subject, $kind, $day, $low, $high, $unit, $grade, $note);
            $trusted = PriceReporter::query()->where('user_id', $user->getKey())->exists();
            $waits = self::waitsFor($user, $market, $row);
            // Told again for the same day: the newer one counts.
            $old = MarketPrice::query()->standing()->where(self::key($row))->where('user_id', $user->getKey())->whereIn('source', MarketPrice::PEOPLE)->where('state', '<>', MarketPrice::REFUSED)->lockForUpdate()->get()->all();

            $price = self::write($row + ['source' => $trusted ? 'reporter' : 'person', 'state' => $waits !== null ? MarketPrice::WAITING : ($trusted ? MarketPrice::CHECKED : MarketPrice::NEW), 'waits_for' => $waits,
                'user_id' => $user->getKey(), 'checked_at' => $trusted && $waits === null ? now() : null, 'form_key' => $formKey], $old);
            self::agree($price);

            return $price->refresh();
        });
    }

    /** Prices this person told today (Dhaka), corrected and refused ones too. */
    public static function toldToday(User $user): int
    {
        return MarketPrice::query()->where('user_id', $user->getKey())->whereIn('source', MarketPrice::PEOPLE)->where('created_at', '>=', Carbon::now('Asia/Dhaka')->startOfDay()->utc())->count();
    }

    /** The admin found it right. */
    public static function approve(MarketPrice $price, User $by): MarketPrice
    {
        return self::decide($price, function (MarketPrice $price) use ($by) {
            if ($price->state === MarketPrice::CHECKED) {
                return;
            }

            $price->forceFill(['state' => MarketPrice::CHECKED, 'waits_for' => null, 'checked_by' => $by->getKey(), 'checked_at' => now()])->save();
            self::note('approved', $price);
        });
    }

    /** It does not count any more; the person who told it reads why. */
    public static function refuse(MarketPrice $price, User $by, string $reason): MarketPrice
    {
        return self::decide($price, function (MarketPrice $price) use ($by, $reason) {
            $price->forceFill(['state' => MarketPrice::REFUSED, 'reason' => $reason, 'checked_by' => $by->getKey(), 'checked_at' => now()])->save();
            self::note('refused', $price, ['reason' => $reason]);
        });
    }

    /** Other sums in place of the told ones; the old row stays and points at the new one. */
    public static function correct(MarketPrice $price, User $by, int $low, ?int $high, string $unit, string $reason): MarketPrice
    {
        return DB::transaction(function () use ($price, $by, $low, $high, $unit, $reason) {
            self::locked($price->market, false);
            $price = self::standing($price);
            $row = self::row($price->market, $price->subject, $price->kind, $price->day->toDateString(), $low, $high, $unit, $price->grade, null, false);
            $olds = collect([$price, self::office($row)->lockForUpdate()->first()])->filter()->unique('id')->all();
            $new = self::write($row + ['source' => 'admin', 'state' => MarketPrice::CHECKED, 'user_id' => $by->getKey(), 'checked_by' => $by->getKey(), 'checked_at' => now(), 'reason' => $reason], $olds);

            Audit::record('platform.market_price.corrected', $new, summary: __('market_prices.audit.corrected', self::words($new), 'bn'),
                changes: ['low' => [self::told($price, 'low'), self::told($new, 'low')], 'high' => [self::told($price, 'high'), self::told($new, 'high')]], meta: ['reason' => $reason], business: false);

            return $new;
        });
    }

    /** What somebody tells counts as checked from now on, or no longer. Prices told before stay as they are. */
    public static function trust(User $person, bool $on, User $by): void
    {
        DB::transaction(function () use ($person, $on, $by) {
            $changed = $on
                ? PriceReporter::query()->insertOrIgnore(['id' => (string) Str::uuid7(), 'user_id' => $person->getKey(), 'added_by' => $by->getKey(), 'created_at' => now(), 'updated_at' => now()])
                : PriceReporter::query()->where('user_id', $person->getKey())->delete();

            if ($changed > 0) {
                Audit::record('platform.market_price.reporter.'.($on ? 'added' : 'removed'), $person, summary: __('market_prices.audit.reporter_'.($on ? 'added' : 'removed'), [], 'bn'), business: false);
            }
        });
    }

    /**
     * What things usually cost at a market: the middle of the last days there,
     * else in the district, else in the division. For checking figures only.
     *
     * @param  list<string>  $subjectIds
     * @return array<string, int> "subject id|kind" => milli
     */
    public static function usual(PriceMarket $market, array $subjectIds, string $day, string $grade = '', ?User $without = null): array
    {
        $rows = DB::table('market_prices as p')->join('price_markets as m', 'm.id', '=', 'p.price_market_id')
            ->whereNull('p.replaced_at')->whereIn('p.state', [MarketPrice::NEW, MarketPrice::CHECKED])->where('p.grade', $grade)
            ->whereIn('p.price_subject_id', $subjectIds)->whereBetween('p.day', [Carbon::parse($day)->subDays(PriceSettings::get('far_days'))->toDateString(), $day])
            ->where('m.division_id', $market->division_id)
            // Somebody's own unchecked prices say nothing about their next one.
            ->when($without !== null, fn ($q) => $q->where(fn ($w) => $w->where('p.state', MarketPrice::CHECKED)->orWhereNull('p.user_id')->orWhere('p.user_id', '<>', $without->getKey())))
            ->get(['p.price_subject_id', 'p.price_market_id', 'p.kind', 'p.middle_milli', 'p.state', 'm.district_id']);

        $out = [];

        foreach ($rows->groupBy(fn ($r) => $r->price_subject_id.'|'.$r->kind) as $key => $of) {
            $near = $of->where('price_market_id', $market->getKey());
            $near = $near->isNotEmpty() ? $near : $of->where('district_id', $market->district_id);
            $near = $near->isNotEmpty() ? $near : $of;
            // Checked ones when there are any: a few unchecked prices must not make room for the next.
            $checked = $near->where('state', MarketPrice::CHECKED);
            $out[$key] = PriceBook::middle(($checked->isNotEmpty() ? $checked : $near)->map(fn ($r) => (int) $r->middle_milli)->values()->all());
        }

        return $out;
    }

    /** Is a sum far from the usual one (settings far_low, far_high)? */
    public static function isFar(int $milli, int $usual): bool
    {
        return $milli * 100 < $usual * PriceSettings::get('far_low') || $milli * 100 > $usual * PriceSettings::get('far_high');
    }

    /** The names of people are taken off their old prices. @return int how many rows */
    public static function forgetOld(): int
    {
        $before = Carbon::now('Asia/Dhaka')->subMonths(PriceSettings::get('forget_months'))->utc();

        return \App\Support\Privacy\Retention::free(MarketPrice::query(), 'account', people: ['user_id'])->whereIn('source', MarketPrice::PEOPLE)->whereNotNull('user_id')->where('created_at', '<', $before)->toBase()->update(['user_id' => null, 'form_key' => null]);
    }

    /** An account goes: the prices stay without the person, the words the person wrote do not. */
    public static function forget(string $userId): void
    {
        MarketPrice::query()->where('user_id', $userId)->whereIn('source', MarketPrice::PEOPLE)->toBase()->update(['user_id' => null, 'form_key' => null, 'note' => null]);
        PriceMarket::query()->where('proposed_by', $userId)->toBase()->update(['proposed_by' => null]);
        PriceReporter::query()->where('user_id', $userId)->delete();
    }

    /** "আলু, নয়াহাট, 2026-12-23" for the audit log. */
    public static function words(MarketPrice $price): array
    {
        return ['subject' => $price->subject->name_bn, 'market' => $price->market->name_bn, 'day' => $price->day->toDateString()];
    }

    /** Checked and turned into a row, or a PriceException. */
    private static function row(PriceMarket $market, PriceSubject $subject, string $kind, string $day, int $low, ?int $high, ?string $unit, ?string $grade, ?string $note, bool $open = true): array
    {
        $unit ??= $subject->unit;
        $high ??= $low;
        $grade = trim((string) $grade);
        $grades = $subject->gradeWords();

        if ($open && $market->state !== PriceMarket::ACTIVE) {
            throw new PriceException('market_closed', [], 'market');
        }

        if ($open && ! $subject->is_active) {
            throw new PriceException('subject_off', [], 'subject');
        }

        if (! in_array($kind, MarketPrice::KINDS, true)) {
            throw new PriceException('kind', [], 'kind');
        }

        if (! in_array($unit, $subject->units(), true)) {
            throw new PriceException('unit', ['units' => implode(', ', array_map(fn (string $u) => PriceUnits::label($u), $subject->units()))], 'unit');
        }

        if ($day > PriceBook::today()) {
            throw new PriceException('future', [], 'day');
        }

        if ($open && $grade !== '' && ! in_array($grade, $grades, true)) {
            throw new PriceException('grade', ['grades' => implode(', ', $grades)], 'grade');
        }

        if ($low <= 0 || $high > self::MOST_PAISA) {
            throw new PriceException('sum');
        }

        if ($high < $low) {
            throw new PriceException('order', [], 'high');
        }

        $from = PriceUnits::toMilli($low, $unit);
        $to = PriceUnits::toMilli($high, $unit);

        return ['price_subject_id' => $subject->getKey(), 'price_market_id' => $market->getKey(), 'kind' => $kind, 'grade' => $grade === ($grades[0] ?? '') ? '' : $grade, 'day' => $day, 'unit' => $unit,
            'told_low_paisa' => $low, 'told_high_paisa' => $high, 'low_milli' => $from, 'high_milli' => $to, 'middle_milli' => intdiv($from + $to + 1, 2), 'note' => filled($note) ? $note : null];
    }

    /** What makes two prices the same question. */
    private static function key(array $row): array
    {
        return array_intersect_key($row, ['price_subject_id' => 1, 'price_market_id' => 1, 'kind' => 1, 'grade' => 1, 'day' => 1]);
    }

    private static function office(array $row): Builder
    {
        return MarketPrice::query()->standing()->where(self::key($row))->where('state', MarketPrice::CHECKED)->whereIn('source', MarketPrice::OFFICE);
    }

    /** @param list<MarketPrice> $olds rows the new one stands in place of */
    private static function write(array $row, array $olds): MarketPrice
    {
        // First the old ones step back, then the new one comes: only one can stand (unique index).
        foreach ($olds as $old) {
            $old->forceFill(['replaced_at' => now()])->save();
        }

        $price = MarketPrice::query()->create($row);

        foreach ($olds as $old) {
            $old->forceFill(['replaced_by_id' => $price->getKey()])->save();
        }

        return $price;
    }

    /** person, first or far; null = it counts at once. */
    private static function waitsFor(User $user, PriceMarket $market, array $row): ?string
    {
        $refused = MarketPrice::query()->where('user_id', $user->getKey())->whereIn('source', MarketPrice::PEOPLE)->where('state', MarketPrice::REFUSED)->where('checked_at', '>=', now()->subDays(PriceSettings::get('refused_days')))->count();

        if ($refused >= PriceSettings::get('refused_max')) {
            return 'person';
        }

        $usual = self::usual($market, [$row['price_subject_id']], $row['day'], $row['grade'], $user)[$row['price_subject_id'].'|'.$row['kind']] ?? null;

        return match (true) {
            $usual === null => 'first',
            // Both ends: "১ থেকে ৩০০০" has a middle that looks fine.
            self::isFar($row['low_milli'], $usual) || self::isFar($row['high_milli'], $usual) => 'far',
            default => null,
        };
    }

    /** Enough people within a few percent of each other: their prices are checked, waiting ones too. */
    private static function agree(MarketPrice $price): void
    {
        if ($price->state === MarketPrice::CHECKED || $price->waits_for === 'person') {
            return;
        }

        $days = PriceSettings::get('agree_days');
        $room = 100 + PriceSettings::get('agree_percent');
        $mine = $price->middle_milli;

        $rows = MarketPrice::query()->standing()->whereIn('source', MarketPrice::PEOPLE)->whereNotNull('user_id')->where('state', '<>', MarketPrice::REFUSED)
            ->where(fn ($q) => $q->whereNull('waits_for')->orWhere('waits_for', '<>', 'person'))
            ->where(array_diff_key(self::key($price->getAttributes()), ['day' => 1]))
            ->whereBetween('day', [$price->day->copy()->subDays($days)->toDateString(), $price->day->copy()->addDays($days)->toDateString()])
            ->orderBy('middle_milli')->lockForUpdate()->get();

        foreach ($rows as $lowest) {
            $least = $lowest->middle_milli;
            $near = $rows->filter(fn (MarketPrice $r) => $r->middle_milli >= $least && $r->middle_milli * 100 <= $least * $room);

            if ($least > $mine || ! $near->contains('id', $price->getKey())) {
                continue;
            }

            if (self::people($near->pluck('user_id')->unique()->values()->all()) >= PriceSettings::get('agree_people')) {
                MarketPrice::query()->whereIn('id', $near->where('state', '<>', MarketPrice::CHECKED)->pluck('id'))->update(['state' => MarketPrice::CHECKED, 'waits_for' => null, 'checked_at' => now()]);

                return;
            }
        }
    }

    /** How many of these people are independent: those who work in the same business count as one. @param list<string> $userIds */
    private static function people(array $userIds): int
    {
        $group = array_combine($userIds, $userIds);
        $shared = Membership::withoutGlobalScope('business')->whereIn('user_id', $userIds)->where('status', Membership::ACTIVE)->get(['user_id', 'business_id'])->groupBy('business_id');

        foreach ($shared as $members) {
            $names = $members->map(fn ($m) => $group[$m->user_id])->unique();
            $group = array_map(fn (string $g) => $names->contains($g) ? $names->first() : $g, $group);
        }

        return count(array_unique($group));
    }

    private static function decide(MarketPrice $price, \Closure $do): MarketPrice
    {
        return DB::transaction(function () use ($price, $do) {
            self::locked($price->market, false);
            $price = self::standing($price);
            $do($price);

            return $price;
        });
    }

    /** The row as it is now; refused when somebody else was quicker. */
    private static function standing(MarketPrice $price): MarketPrice
    {
        $price = MarketPrice::query()->with(['subject', 'market'])->lockForUpdate()->findOrFail($price->getKey());

        if ($price->replaced_at !== null || $price->state === MarketPrice::REFUSED) {
            throw new PriceException('gone');
        }

        return $price;
    }

    private static function locked(PriceMarket $market, bool $fresh = true): PriceMarket
    {
        $row = PriceMarket::query()->whereKey($market->getKey())->lockForUpdate()->firstOrFail();

        return $fresh ? $row : $market;
    }

    private static function told(MarketPrice $price, string $end): string
    {
        return Money::toTaka($price->{'told_'.$end.'_paisa'}).' / '.PriceUnits::label($price->unit, true);
    }

    private static function note(string $what, MarketPrice $price, array $meta = []): void
    {
        Audit::record('platform.market_price.'.$what, $price, summary: __('market_prices.audit.'.$what, self::words($price), 'bn'), meta: $meta, business: false);
    }
}
