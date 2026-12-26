<?php

namespace App\Modules\EidSeasons\Support;

use App\Models\Business;
use App\Modules\EidSeasons\Models\EidSeason;
use App\Support\Audit\Audit;
use App\Support\Display;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/**
 * M62.05 The only writer of eid_seasons. The days are typed and can be moved,
 * since the moon decides them; the software reckons no festival. A season is
 * called off, never deleted: its sales stay to compare with. Two seasons may
 * overlap, but never with discounts on the same day (SeasonDiscounts). Added by
 * hand (batch 38).
 */
final class Seasons
{
    /** @return Builder<EidSeason> */
    public static function query(Business $business): Builder
    {
        return EidSeason::query()->withoutGlobalScope('business')->where('eid_seasons.business_id', $business->getKey());
    }

    /** The season that runs today; the one with the nearest end when there are two. */
    public static function running(Business $business): ?EidSeason
    {
        $today = self::today();

        return self::query($business)->whereNull('off_at')->where('starts_on', '<=', $today)->where('ends_on', '>=', $today)->orderBy('ends_on')->first();
    }

    /**
     * @param  array{name: string, year_words: ?string, starts_on: string, ends_on: string, target_paisa: ?int, note: ?string}  $data
     *
     * @throws SeasonException days, long, there, overlap, discount_days
     */
    public static function save(Business $business, ?EidSeason $season, array $data, string $userId): EidSeason
    {
        return self::locked($business, function () use ($business, $season, $data, $userId) {
            $row = $season === null ? new EidSeason : self::query($business)->findOrFail($season->getKey());
            [$from, $to] = [$data['starts_on'], $data['ends_on']];
            $to >= $from || throw new SeasonException('days', [], 'ends_on');
            $most = (int) SeasonSettings::get('days_max');
            CarbonImmutable::parse($from)->diffInDays(CarbonImmutable::parse($to)) < $most || throw new SeasonException('long', ['n' => Display::number($most)], 'ends_on');
            // The same form twice, or the same season typed twice.
            self::query($business)->whereNull('off_at')->where('name', $data['name'])->where('starts_on', $from)->when($row->exists, fn ($q) => $q->whereKeyNot($row->getKey()))->exists() && throw new SeasonException('there', ['name' => $data['name']], 'starts_on');
            $facts = fn () => ['name' => $row->name, 'year_words' => $row->year_words, 'starts_on' => $row->starts_on?->toDateString(), 'ends_on' => $row->ends_on?->toDateString()];
            $before = $row->exists ? $facts() : null;
            $row->forceFill($data + ['business_id' => $business->getKey()] + ($before === null ? ['created_by' => $userId] : []))->save();
            $before === null || SeasonDiscounts::stillFit($business, $row);
            $changes = $before === null ? [] : Audit::compare($before, $facts());
            ($before === null || $changes !== []) && Audit::record('commerce.tailoring.season.'.($before === null ? 'created' : 'updated'), $row, summary: __('eid_seasons.audit.'.($before === null ? 'created' : 'updated'), ['name' => $row->label()], 'bn'), changes: $changes, business: $business);

            return $row;
        });
    }

    /** Called off: its discounts stop now. Or back again, without discounts. */
    public static function setOff(Business $business, EidSeason $season, bool $off): void
    {
        self::locked($business, function () use ($business, $season, $off) {
            $row = self::query($business)->findOrFail($season->getKey());

            if (($row->off_at !== null) === $off) {
                return;
            }

            $row->forceFill(['off_at' => $off ? now() : null])->save();
            $off && $row->discounts()->whereNull('stopped_at')->update(['stopped_at' => now(), 'updated_at' => now()]);
            Audit::record('commerce.tailoring.season.'.($off ? 'off' : 'on'), $row, summary: __('eid_seasons.audit.'.($off ? 'off' : 'on'), ['name' => $row->label()], 'bn'), business: $business);
        });
    }

    /** One at a time for all that writes seasons and discounts of a shop. @template T @param \Closure(): T $do @return T */
    public static function locked(Business $business, \Closure $do): mixed
    {
        return DB::transaction(function () use ($business, $do) {
            DB::select('select pg_advisory_xact_lock(hashtext(?))', ['eid.seasons:'.$business->getKey()]);

            return $do();
        });
    }

    public static function today(): string
    {
        return CarbonImmutable::now('Asia/Dhaka')->toDateString();
    }
}
