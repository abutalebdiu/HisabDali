<?php

namespace App\Modules\GateBook\Support;

use App\Models\Business;
use App\Modules\Flats\Models\Flat;
use App\Modules\Flats\Support\FlatException;
use App\Modules\Flats\Support\Flats;
use App\Modules\Flats\Support\FlatSettings;
use App\Modules\GateBook\Models\GateVisit;
use App\Support\Audit\Audit;
use App\Support\Display;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * M50.06 Whether the gate book of a building is on, how many days its lines
 * are kept and whom to ask, kept with the other settings of the building
 * (FlatSettings: gate_on, gate_days, gate_ask). Off until somebody who may
 * switches it on; limits are config('hisabdali.gate_book'). Added by hand
 * (batch 51).
 */
final class GateBook
{
    private const FIXED = [
        // Days a line is kept: at the start, least, most.
        'days' => 30, 'days_min' => 7, 'days_max' => 180,
        // How far back "came at" may be set; after how many hours a line without a time out counts as out.
        'back_hours' => 12, 'open_hours' => 24,
        // People on one line; lines on a page; whole mobiles one person may look at in an hour.
        'people_max' => 50, 'per_page' => 50, 'numbers_per_hour' => 20,
    ];

    public static function get(string $key): int
    {
        return (int) (config('hisabdali.gate_book.'.$key) ?? self::FIXED[$key]);
    }

    public static function today(): string
    {
        return CarbonImmutable::now('Asia/Dhaka')->toDateString();
    }

    public static function isOn(Business $business): bool
    {
        return (bool) FlatSettings::of($business)['gate_on'];
    }

    public static function days(Business $business): int
    {
        return min(self::get('days_max'), max(self::get('days_min'), (int) (FlatSettings::of($business)['gate_days'] ?? self::get('days'))));
    }

    /** Whom a visitor may ask, as the notice says it. */
    public static function ask(Business $business): string
    {
        return (string) (FlatSettings::of($business)['gate_ask'] ?? '') ?: (string) __('gate_book.office');
    }

    /** The first day whose lines are still kept. */
    public static function firstDay(Business $business): string
    {
        return CarbonImmutable::now('Asia/Dhaka')->subDays(self::days($business))->toDateString();
    }

    /** Who came at this moment or before and has no time out counts as out. */
    public static function openSince(): CarbonImmutable
    {
        return CarbonImmutable::now('UTC')->subHours(self::get('open_hours'));
    }

    /** Switches it on, or changes the days and whom to ask. The role of the guard is made the first time. */
    public static function open(Business $business, int $days, ?string $ask): void
    {
        DB::transaction(function () use ($business, $days, $ask) {
            $was = self::isOn($business);
            FlatSettings::save($business, ['gate_on' => true, 'gate_days' => $days, 'gate_ask' => $ask]);
            $was || Audit::record('community.building.gate.opened', $business, summary: __('gate_book.audit.opened', [], 'bn'), meta: ['days' => $days], business: $business);
            GateRoles::guard($business);
        });
    }

    /** Switches it off; with $wipe every line goes for good. What is left goes by its days, as before. @return int lines deleted */
    public static function close(Business $business, bool $wipe): int
    {
        return DB::transaction(function () use ($business, $wipe) {
            $was = self::isOn($business);
            // Holds the row of the business, so nobody writes a line meanwhile (holdOpen).
            FlatSettings::save($business, ['gate_on' => false]);
            $gone = $wipe ? DB::table('gate_visits')->where('business_id', $business->getKey())->delete() : 0;
            ($was || $gone > 0) && Audit::record('community.building.gate.closed', $business, summary: __('gate_book.audit.'.($wipe ? 'wiped' : 'closed'), ['n' => Display::number($gone)], 'bn'), meta: ['deleted' => $gone], business: $business);

            return $gone;
        });
    }

    /** First step of every writer, inside its transaction: the book is on and stays so until the end. @throws FlatException off */
    public static function holdOpen(Business $business): void
    {
        $row = Business::query()->whereKey($business->getKey())->sharedLock()->firstOrFail();
        self::isOn($row) || throw new FlatException('off', [], 'form', 'gate_book');
    }

    /** Flats for a picker, by number only: a guard does not need to see who owns them. @return Collection<int, Flat> */
    public static function flats(Business $business, bool $away = false): Collection
    {
        return Flats::sorted(Flat::query()->withoutGlobalScope('business')->where('flats.business_id', $business->getKey())->when(! $away, fn ($q) => $q->active())->get());
    }

    /** @return array<string, string> what is written, why, how long, who sees it, whom to ask */
    public static function notice(Business $business): array
    {
        $say = ['days' => Display::number(self::days($business)), 'ask' => self::ask($business)];

        return collect((array) __('gate_book.notice.lines'))->map(fn (string $line, string $key) => (string) __('gate_book.notice.lines.'.$key, $say))->all();
    }
}
