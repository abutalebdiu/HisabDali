<?php

namespace App\Modules\MyDays\Support;

use App\Models\Business;
use App\Modules\MyDays\Models\MyDay;
use App\Modules\Properties\Support\Houses;
use App\Support\Audit\Audit;
use App\Support\Display;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * M56.04 The only writer of my_days, and when a day comes. A day on 29
 * February is kept on 28 February in the other years. The change log says
 * that a day was written, never whose. Added by hand (batch 34).
 */
final class Days
{
    private const DEFAULTS = ['remind' => [0, 1, 7], 'remind_start' => [0, 1], 'most' => 500, 'job_time' => '08:30', 'year_from' => 1900];

    public static function get(string $key): mixed
    {
        return config('hisabdali.my_days.'.$key, self::DEFAULTS[$key] ?? null);
    }

    public static function today(): string
    {
        return CarbonImmutable::now('Asia/Dhaka')->toDateString();
    }

    /** "৫ মার্চ". */
    public static function words(CarbonImmutable $day, bool $year = false): string
    {
        return Display::number($day->day).' '.__('my_days.months.'.$day->month).($year ? ' '.Display::digits((string) $day->year) : '');
    }

    /** All days with what is encrypted opened, the next one first. @return Collection<int, object{row: MyDay, name: string, year: ?int, words: ?string, next: CarbonImmutable, left: int, turns: ?int}> */
    public static function coming(Business $business, ?string $today = null): Collection
    {
        $from = CarbonImmutable::parse($today ?? self::today());

        return self::query($business)->orderBy('created_at')->get()->map(fn (MyDay $d) => self::seen($d, $from))->sortBy(fn (object $d) => $d->next->toDateString())->values();
    }

    /** One day as the pages show it. */
    public static function seen(MyDay $row, CarbonImmutable $from): object
    {
        $c = $row->content();
        $next = self::next($row->month, $row->day, $from);

        return (object) ['row' => $row, 'name' => (string) $c['name'], 'year' => $c['year'], 'words' => $c['words'], 'next' => $next, 'left' => (int) $from->startOfDay()->diffInDays($next), 'turns' => self::turns($c['year'], $next)];
    }

    /** How many years it is on that day; null without a year. */
    public static function turns(?int $year, CarbonImmutable $on): ?int
    {
        return $year !== null && $on->year > $year ? $on->year - $year : null;
    }

    /** The first time from that day on. */
    public static function next(int $month, int $day, CarbonImmutable $from): CarbonImmutable
    {
        $from = CarbonImmutable::parse($from->toDateString());
        $on = self::in($month, $day, $from->year);

        return $on->lt($from) ? self::in($month, $day, $from->year + 1) : $on;
    }

    /** The day in a year; 29 February is 28 February when the year has no 29th. */
    public static function in(int $month, int $day, int $year): CarbonImmutable
    {
        $first = CarbonImmutable::create($year, $month, 1)->startOfDay();

        return $first->setDay(min($day, $first->daysInMonth));
    }

    public static function find(Business $business, ?string $id): ?MyDay
    {
        return $id !== null && Str::isUuid($id) ? self::query($business)->find($id) : null;
    }

    /**
     * @param  array<string, mixed>  $data  kind, name, day, month, year, words, remind (days before), form_key
     *
     * @throws DayException too_many
     */
    public static function add(Business $business, array $data, string $userId): MyDay
    {
        return DB::transaction(function () use ($business, $data, $userId) {
            DB::select('select pg_advisory_xact_lock(hashtext(?))', ['my.days:'.$business->getKey()]);
            $key = Str::isUuid($data['form_key'] ?? null) ? strtolower((string) $data['form_key']) : null;

            // The same form sent twice is one day.
            if ($key !== null && ($there = self::query($business)->where('form_key', $key)->first()) !== null) {
                return $there;
            }

            $most = (int) self::get('most');
            self::query($business)->count() < $most || throw new DayException('too_many', ['n' => Display::number($most)], 'name');
            $row = (new MyDay)->forceFill(['business_id' => $business->getKey(), 'created_by' => $userId, 'form_key' => $key]);
            self::fill($row, $data)->save();
            self::log('created', $row);

            return $row;
        });
    }

    /** @param array<string, mixed> $data */
    public static function update(MyDay $day, array $data): MyDay
    {
        return DB::transaction(function () use ($day, $data) {
            $row = MyDay::query()->withoutGlobalScope('business')->whereKey($day->getKey())->lockForUpdate()->firstOrFail();
            self::fill($row, $data);

            if (! $row->isDirty()) {
                return $row;
            }
            // On another day it is told again.
            $row->isDirty(['month', 'day']) && $row->forceFill(['told_for' => null, 'told_step' => null]);
            $row->save();
            self::log('updated', $row);

            return $row;
        });
    }

    public static function remove(MyDay $day): void
    {
        DB::transaction(function () use ($day) {
            self::log('removed', $day);
            $day->delete();
        });
    }

    /** M01.08: the owner's account is deleted and the business closed with it. */
    public static function forget(string $userId): void
    {
        DB::table('my_days')->whereIn('business_id', DB::table('businesses')->where('owner_id', $userId)->where('status', 'closed')->select('id'))->delete();
    }

    /** @param array<string, mixed> $data */
    private static function fill(MyDay $row, array $data): MyDay
    {
        $data = Houses::clean($data);
        $remind = array_values(array_unique(array_map('intval', (array) ($data['remind'] ?? []))));
        rsort($remind);
        $row->forceFill(['kind' => $data['kind'], 'month' => (int) $data['month'], 'day' => (int) $data['day'], 'remind' => implode(',', $remind)]);
        $packed = Houses::pack(['name' => $data['name'], 'year' => filled($data['year'] ?? null) ? (int) $data['year'] : null, 'words' => $data['words'] ?? null]);
        // The same words in a new envelope are no change.
        $packed === $row->data || $row->data = $packed;

        return $row;
    }

    private static function query(Business $business): \Illuminate\Database\Eloquent\Builder
    {
        return MyDay::query()->withoutGlobalScope('business')->where('business_id', $business->getKey());
    }

    private static function log(string $what, MyDay $row): void
    {
        Audit::record('home.assistant.day.'.$what, $row, summary: __('my_days.audit.'.$what, [], 'bn'), business: (string) $row->business_id);
    }
}
