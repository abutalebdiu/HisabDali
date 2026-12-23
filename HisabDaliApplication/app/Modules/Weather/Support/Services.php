<?php

namespace App\Modules\Weather\Support;

use App\Modules\Weather\Models\WeatherService;
use App\Modules\Weather\Support\Providers\FakeWeather;
use App\Modules\Weather\Support\Providers\OpenMeteoCommercial;
use App\Modules\Weather\Support\Providers\OpenWeather;
use App\Modules\Weather\Support\Providers\WeatherProvider;
use App\Support\Audit\Audit;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * M28.01 The services the admin can choose from, their keys, the switch and
 * the calls of each day. The only writer of weather_services and
 * weather_calls. The switch cannot be on without a key, and a day never has
 * more calls than the admin allows, whoever asks. Added by hand (batch 25).
 */
final class Services
{
    /** @var array<string, class-string<WeatherProvider>> */
    public const CLASSES = ['open_meteo' => OpenMeteoCommercial::class, 'openweather' => OpenWeather::class, 'fake' => FakeWeather::class];

    /** What may be chosen here: made-up weather only on a local copy and in tests. @return list<string> */
    public static function choices(): array
    {
        return array_values(array_filter(array_keys(self::CLASSES), fn (string $key) => $key !== FakeWeather::key() || app()->environment('local', 'testing')));
    }

    public static function chosen(): string
    {
        $key = (string) WeatherSettings::get('service');

        return in_array($key, self::choices(), true) ? $key : OpenMeteoCommercial::key();
    }

    public static function row(string $key): WeatherService
    {
        return WeatherService::query()->find($key) ?? (new WeatherService)->forceFill(['key' => $key]);
    }

    /** Switched on, and the chosen service is one that may be used here. */
    public static function isOn(): bool
    {
        return (bool) WeatherSettings::get('on') && in_array((string) WeatherSettings::get('service'), self::choices(), true);
    }

    public static function hasKey(string $key): bool
    {
        return ! (self::CLASSES[$key])::needsKey() || self::secret(self::row($key)) !== '';
    }

    /** @throws WeatherException when it needs a key and has none */
    public static function provider(string $key): WeatherProvider
    {
        $class = self::CLASSES[$key];

        if (! $class::needsKey()) {
            return new $class;
        }

        $secret = self::secret(self::row($key));

        return $secret === '' ? throw new WeatherException('no_key', 'api_key') : new $class($secret);
    }

    /**
     * The service, its key and the switch, in one step. An empty key keeps
     * the one that is there.
     *
     * @throws WeatherException
     */
    public static function save(string $key, bool $on, ?string $apiKey, bool $forget): void
    {
        DB::transaction(function () use ($key, $on, $apiKey, $forget) {
            if (! in_array($key, self::choices(), true)) {
                throw new WeatherException('unknown');
            }

            $row = WeatherService::query()->lockForUpdate()->find($key) ?? (new WeatherService)->forceFill(['key' => $key]);
            $apiKey = trim((string) $apiKey);

            if ($apiKey !== '' || $forget) {
                // A new key starts with a clean slate.
                $row->forceFill(['api_key' => $apiKey === '' ? null : $apiKey, 'fails' => 0, 'paused_until' => null, 'last_error' => null, 'last_error_at' => null])->save();
                // That it changed, never what it is.
                Audit::record('platform.weather.key.'.($apiKey === '' ? 'removed' : 'saved'), $row, summary: __('weather_admin.audit.key_'.($apiKey === '' ? 'removed' : 'saved'), ['name' => $row->label()], 'bn'), business: false);
            }

            if ($on && ! self::hasKey($key)) {
                throw new WeatherException('no_key', 'api_key');
            }

            WeatherSettings::save(['on' => $on ? 1 : 0, 'service' => $key]);
        });
    }

    /** One call of today, or false when the day's number is used up. Safe when two ask at once. */
    public static function take(string $key): bool
    {
        $day = self::today();
        DB::table('weather_calls')->insertOrIgnore(['id' => (string) Str::uuid7(), 'day' => $day, 'service' => $key, 'calls' => 0, 'failed' => 0, 'refused' => 0, 'created_at' => now(), 'updated_at' => now()]);
        $row = fn () => DB::table('weather_calls')->where('day', $day)->where('service', $key);

        if ($row()->where('calls', '<', (int) WeatherSettings::get('calls_a_day'))->increment('calls', 1, ['updated_at' => now()]) === 1) {
            return true;
        }

        $row()->increment('refused', 1, ['updated_at' => now()]);
        WeatherNotices::trouble($key, 'used_up');

        return false;
    }

    /** @return array{calls: int, failed: int, refused: int} */
    public static function callsToday(string $key): array
    {
        $row = DB::table('weather_calls')->where('day', self::today())->where('service', $key)->first();

        return ['calls' => (int) ($row->calls ?? 0), 'failed' => (int) ($row->failed ?? 0), 'refused' => (int) ($row->refused ?? 0)];
    }

    public static function worked(string $key): void
    {
        $row = self::row($key);
        $row->forceFill(['fails' => 0, 'paused_until' => null, 'last_ok_at' => now()])->save();
    }

    /** Counts a failure; after some of them, or at once when asking again cannot help, nothing is asked for a while and the admins hear of it. */
    public static function failed(string $key, WeatherException $why): void
    {
        DB::table('weather_calls')->where('day', self::today())->where('service', $key)->increment('failed', 1, ['updated_at' => now()]);
        $row = self::row($key);
        $fails = $row->fails + 1;
        $pause = $why->lasts() || $fails >= (int) WeatherSettings::get('pause_after');
        $row->forceFill(['fails' => $pause ? 0 : $fails, 'last_error' => $why->key, 'last_error_at' => now(), 'paused_until' => $pause ? now()->addMinutes((int) WeatherSettings::get('pause_minutes')) : $row->paused_until])->save();

        if ($pause) {
            WeatherNotices::trouble($key, $why->key);
        }
    }

    /** A failure of the admin's own test: written down, without a pause, since the admin sees it. */
    public static function noted(string $key, WeatherException $why): void
    {
        DB::table('weather_calls')->where('day', self::today())->where('service', $key)->increment('failed', 1, ['updated_at' => now()]);
        self::row($key)->forceFill(['last_error' => $why->key, 'last_error_at' => now()])->save();
    }

    public static function today(): string
    {
        return CarbonImmutable::now('Asia/Dhaka')->toDateString();
    }

    /** A key that this server cannot read any more (another APP_KEY) counts as none. */
    private static function secret(WeatherService $row): string
    {
        try {
            return (string) $row->api_key;
        } catch (DecryptException) {
            return '';
        }
    }
}
