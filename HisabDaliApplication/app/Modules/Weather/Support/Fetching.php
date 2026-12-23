<?php

namespace App\Modules\Weather\Support;

use App\Modules\Weather\Models\WeatherDay;
use App\Modules\Weather\Models\WeatherPlace;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/**
 * M28.01 Asks the service for the places that need it (run(), every minute,
 * routes/console.php) and keeps what it told. The only writer of
 * weather_days. No page waits for it: when the service fails, the last
 * forecast stays with its time. Added by hand (batch 25).
 */
final class Fetching
{
    /** @return int places that got a new forecast */
    public static function run(): int
    {
        if (! Services::isOn() || Services::row(Services::chosen())->isPaused()) {
            return 0;
        }

        $started = microtime(true);
        $done = 0;

        // First what a page waits for, then the oldest.
        foreach (self::due()->orderByRaw('case when fetched_at is null and wanted_at is not null then 0 else 1 end')->orderByRaw('fetched_at asc nulls first')->limit((int) WeatherSettings::get('per_run'))->get() as $place) {
            $result = self::place($place);

            if ($result === null || microtime(true) - $started > (int) WeatherSettings::get('run_seconds')) {
                break;
            }

            $done += $result ? 1 : 0;
        }

        return $done;
    }

    /** Places in use, or wished for by a page a moment ago, whose forecast is missing or old. */
    public static function due(): Builder
    {
        $now = now();

        return WeatherPlace::query()
            ->where(fn (Builder $q) => $q->where('needed_at', '>=', $now->copy()->subHours(3))->orWhere('wanted_at', '>=', $now->copy()->subHours((int) WeatherSettings::get('wanted_hours'))))
            ->where(fn (Builder $q) => $q->whereNull('fetched_at')->orWhere('fetched_at', '<=', $now->copy()->subHours((int) WeatherSettings::get('every_hours')))
                // Told by another service than the one chosen now.
                ->orWhere('service', '<>', Services::chosen()))
            ->where(fn (Builder $q) => $q->whereNull('tried_at')->orWhereColumn('tried_at', 'fetched_at')->orWhere('tried_at', '<=', $now->copy()->subMinutes((int) WeatherSettings::get('retry_minutes'))));
    }

    /** true: a new forecast is there; false: it failed; null: nothing more may be asked now. */
    private static function place(WeatherPlace $place): ?bool
    {
        $key = Services::chosen();

        try {
            $provider = Services::provider($key);

            if (! Services::take($key)) {
                return null;
            }

            $days = $provider->forecast($place->lat, $place->lng, (int) WeatherSettings::get('days'));
            $kept = self::keep($place, $key, $days, $provider->alerts());

            if ($kept === 0) {
                throw new WeatherException('odd_answer');
            }
        } catch (WeatherException $e) {
            $place->forceFill(['tried_at' => now()])->save();
            Log::warning('weather.service failed', ['service' => $key, 'why' => $e->key, 'status' => $e->status]);
            Services::failed($key, $e);

            return Services::row($key)->isPaused() ? null : false;
        }

        Services::worked($key);

        return true;
    }

    /** The admin's button "চাবি পরীক্ষা": one real question about Dhaka; what comes is shown and not kept. @throws WeatherException */
    public static function test(string $key): DayForecast
    {
        $provider = Services::provider($key);

        if (! Services::take($key)) {
            throw new WeatherException('used_up');
        }

        [$lat, $lng] = config('hisabdali.weather.district_points.dhaka', [23.81, 90.41]);

        try {
            $first = $provider->forecast((float) $lat, (float) $lng, 3)[0];
        } catch (WeatherException $e) {
            Log::warning('weather.service test failed', ['service' => $key, 'why' => $e->key, 'status' => $e->status]);
            Services::noted($key, $e);

            throw $e;
        }

        Services::worked($key);

        return $first;
    }

    /** @param list<DayForecast> $days @param list<array<string, ?string>> $alerts @return int days kept */
    private static function keep(WeatherPlace $place, string $service, array $days, array $alerts): int
    {
        $today = Services::today();
        // Nothing about yesterday, and each day once.
        $days = collect($days)->filter(fn (DayForecast $d) => $d->date >= $today)->keyBy('date');

        if ($days->isEmpty()) {
            return 0;
        }

        DB::transaction(function () use ($place, $service, $days, $alerts, $today) {
            WeatherPlace::query()->whereKey($place->getKey())->lockForUpdate()->first();
            $now = now();
            WeatherDay::query()->where('weather_place_id', $place->getKey())->where('told_on', $today)->whereNotIn('day', $days->keys()->all())->delete();
            WeatherDay::query()->upsert($days->map(fn (DayForecast $d) => [
                'id' => (string) Str::uuid7(), 'weather_place_id' => $place->getKey(), 'day' => $d->date, 'told_on' => $today, 'temp_min' => $d->min, 'temp_max' => $d->max, 'rain_mm' => $d->rain_mm,
                'rain_chance' => $d->rain_chance, 'wind_kmh' => $d->wind_kmh, 'humidity' => $d->humidity, 'code' => $d->code, 'service' => $service, 'created_at' => $now, 'updated_at' => $now,
            ])->values()->all(), ['weather_place_id', 'day', 'told_on'], ['temp_min', 'temp_max', 'rain_mm', 'rain_chance', 'wind_kmh', 'humidity', 'code', 'service', 'updated_at']);
            $place->forceFill(['fetched_at' => $now, 'tried_at' => $now, 'service' => $service, 'alerts' => $alerts === [] ? null : $alerts])->save();
        });

        return $days->count();
    }

    /** At night: of old days only what was told on the day itself and the day before stays; everything goes after some months. @return int rows */
    public static function purge(): int
    {
        $today = Services::today();
        $old = date('Y-m-d', strtotime($today.' -'.(int) WeatherSettings::get('keep_all_days').' days'));
        $gone = WeatherDay::query()->where('told_on', '<', $old)->whereRaw('told_on < day - 1')->delete();
        $end = now('Asia/Dhaka')->subMonthsNoOverflow((int) WeatherSettings::get('keep_months'))->toDateString();
        DB::table('weather_calls')->where('day', '<', $end)->delete();

        return $gone + WeatherDay::query()->where('told_on', '<', $end)->delete();
    }
}
