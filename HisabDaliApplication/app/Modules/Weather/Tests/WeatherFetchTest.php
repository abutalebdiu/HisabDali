<?php

namespace App\Modules\Weather\Tests;

use App\Models\BusinessModule;
use App\Modules\Notifications\Models\Notification;
use App\Modules\Weather\Models\WeatherDay;
use App\Modules\Weather\Models\WeatherPlace;
use App\Modules\Weather\Support\DayForecast;
use App\Modules\Weather\Support\Fetching;
use App\Modules\Weather\Support\Forecasts;
use App\Modules\Weather\Support\Places;
use App\Modules\Weather\Support\Providers\OpenMeteoCommercial;
use App\Modules\Weather\Support\Providers\OpenWeather;
use App\Modules\Weather\Support\Services;
use App\Modules\Weather\Support\WeatherSettings;
use Carbon\CarbonImmutable;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Tests\TestCase;

/** M28.01 What is asked, for which places, how often, what is kept, and what happens when the service fails. Added by hand (batch 25). */
class WeatherFetchTest extends TestCase
{
    use WeatherTestSetup;

    public function test_one_question_for_a_place_however_many_farms(): void
    {
        $a = $this->farm();
        $b = $this->farm();
        $this->plot($a, 'বাড়ির জমি', $this->dhaka, $this->savar);
        $this->plot($b, 'বগুড়ার জমি', $this->bogura);
        Http::fake(['customer-api.open-meteo.com/*' => Http::response($this->openMeteo())]);

        $this->assertSame(0, Places::collect(), 'Nothing is collected while the service is off');
        $this->serviceOn();
        $this->assertSame(2, Places::collect());
        $this->assertSame(2, Fetching::run());
        $this->assertSame(0, Fetching::run(), 'Not again within the hours');
        Http::assertSentCount(2);
        Http::assertSent(function (Request $r) {
            $q = $r->data();

            return str_starts_with($r->url(), 'https://customer-api.open-meteo.com/v1/forecast?') && $q['apikey'] === self::KEY && $q['timezone'] === 'Asia/Dhaka' && (string) $q['forecast_days'] === '8'
                // The point of the upazila, to about a kilometre, and nothing about the farm.
                && in_array([(string) $q['latitude'], (string) $q['longitude']], [['23.86', '90.27'], ['24.85', '89.37']], true)
                && array_diff(array_keys($q), ['latitude', 'longitude', 'daily', 'timezone', 'forecast_days', 'temperature_unit', 'wind_speed_unit', 'precipitation_unit', 'apikey']) === [];
        });

        $forecast = Forecasts::forBusiness($b);
        $this->assertSame('সাভার, ঢাকা', $forecast->place);
        $this->assertFalse($forecast->stale);
        $this->assertCount(3, $forecast->days);
        $this->assertEquals(new DayForecast('2026-12-20', 17.2, 28.4, 0.0, 10, 9.4, 70, 'cloud'), $forecast->days[0]);
        $this->assertSame(['storm', 'storm'], [$forecast->days[1]->code, $forecast->days[1]->warning]);
        $this->assertSame(['heavy_rain', 'heavy_rain'], [$forecast->days[2]->code, $forecast->days[2]->warning]);

        $this->travel(6)->hours();
        Places::collect();
        $this->assertSame(2, Fetching::run());
        $this->assertSame(6, WeatherDay::query()->count(), 'The same day told twice is one row');
        $this->assertSame(['calls' => 4, 'failed' => 0, 'refused' => 0], Services::callsToday('open_meteo'));
    }

    public function test_only_businesses_with_the_module_on_and_in_use(): void
    {
        $this->serviceOn();
        $farm = $this->farm();
        $this->assertSame(1, Places::collect());
        BusinessModule::query()->where('business_id', $farm->id)->where('module', 'M28')->update(['enabled' => false]);
        $this->assertSame(0, Places::collect());
        BusinessModule::query()->where('business_id', $farm->id)->where('module', 'M28')->update(['enabled' => true]);
        $farm->owner->forceFill(['last_login_at' => now()->subDays(31)])->save();
        $this->assertSame(0, Places::collect(), 'Nobody was here for a month');
        $farm->owner->forceFill(['last_login_at' => now()->subDays(29)])->save();
        $this->assertSame(1, Places::collect());
        $farm->forceFill(['status' => 'suspended'])->save();
        $this->assertSame(0, Places::collect());
    }

    public function test_a_plot_has_its_own_place_and_a_place_without_a_point_has_that_of_the_district(): void
    {
        $farm = $this->farm();
        $this->assertSame('d:'.$this->bogura->id, Places::ofAsset($this->plot($farm, 'ক', $this->bogura))->key);
        $this->assertSame('u:'.$this->savar->id, Places::ofAsset($this->plot($farm, 'খ'))->key, 'No place of its own: that of the business');
        $this->savar->forceFill(['lat' => null, 'lng' => null])->save();
        $spot = Places::ofBusiness($farm);
        $this->assertSame(['d:'.$this->dhaka->id, 23.81, 90.41, 'ঢাকা জেলা'], [$spot->key, $spot->lat, $spot->lng, $spot->label()]);
        $this->dhaka->forceFill(['lat' => '23.700000', 'lng' => '90.400000'])->save();
        $this->assertSame(23.7, Places::ofBusiness($farm)->lat, 'The point the admin wrote goes before the one of the config');
        $farm->forceFill(['district' => 'nowhere', 'upazila' => 'নেই'])->save();
        $this->assertNull(Places::ofBusiness($farm));
        $this->assertNull(Forecasts::forBusiness($farm));
    }

    public function test_openweather_is_read_with_its_own_units_and_warnings(): void
    {
        $farm = $this->farm();
        $this->serviceOn('openweather');
        $noon = fn (int $day) => CarbonImmutable::parse('2026-12-20 12:00', 'Asia/Dhaka')->addDays($day)->getTimestamp();
        Http::fake(['api.openweathermap.org/*' => Http::response([
            'daily' => [
                ['dt' => $noon(0), 'temp' => ['min' => 9.4, 'max' => 24.6], 'humidity' => 93, 'wind_speed' => 5, 'pop' => 0.14, 'weather' => [['id' => 741]]],
                ['dt' => $noon(1), 'temp' => ['min' => 14, 'max' => 27], 'humidity' => 60, 'wind_speed' => 17, 'pop' => 1, 'rain' => 12.34, 'weather' => [['id' => 501]]],
                ['dt' => $noon(2), 'temp' => [], 'weather' => [['id' => 800]]], ['dt' => 'x'], 'nonsense',
            ],
            'alerts' => [['sender_name' => 'BMD', 'event' => "<b>Cyclone</b>\nsignal", 'start' => $noon(0), 'end' => $noon(1), 'description' => 'long'], ['event' => 'Over', 'end' => $noon(-1)], ['nothing' => 1]],
        ])]);
        Places::collect();
        $this->assertSame(1, Fetching::run());
        Http::assertSent(fn (Request $r) => str_starts_with($r->url(), 'https://api.openweathermap.org/data/3.0/onecall?') && $r['appid'] === self::KEY && $r['units'] === 'metric');

        $f = Forecasts::forBusiness($farm);
        $this->assertEquals(new DayForecast('2026-12-20', 9.4, 24.6, 0.0, 14, 18.0, 93, 'fog', 'cold'), $f->days[0]);
        // 17 metres a second are 61 km/h: a storm by our limit, whatever the picture of the service says.
        $this->assertEquals(new DayForecast('2026-12-21', 14.0, 27.0, 12.3, 100, 61.2, 60, 'storm', 'storm'), $f->days[1]);
        $this->assertEquals(new DayForecast('2026-12-22', null, null, 0.0, null, null, null, 'clear'), $f->days[2]);
        $this->assertSame(['Cyclone signal (BMD)'], $f->alerts);
        $this->travel(2)->days();
        $this->assertSame([], Forecasts::forBusiness($farm)->alerts, 'A warning that is over goes');
    }

    public function test_codes(): void
    {
        $this->assertSame(['clear', 'clear', 'cloud', 'fog', 'rain', 'rain', 'heavy_rain', 'rain', 'storm', 'cloud'], array_map(OpenMeteoCommercial::code(...), [0, 1, 3, 45, 51, 61, 65, 80, 95, 40]));
        $this->assertSame(['storm', 'rain', 'rain', 'heavy_rain', 'fog', 'cloud', 'storm', 'clear', 'cloud'], array_map(OpenWeather::code(...), [211, 300, 500, 502, 741, 721, 781, 800, 804]));
    }

    public function test_a_failing_service_leaves_the_last_forecast_and_pauses_and_tells_the_admins(): void
    {
        $farm = $this->farm();
        $admin = $this->signInAdmin(['operations']);
        $this->signInAdmin(['content']);
        $this->serviceOn();
        $answers = [Http::response($this->openMeteo()), ...array_fill(0, 5, Http::response('down', 503))];
        Http::fake(function () use (&$answers) {
            return array_shift($answers) ?? throw new ConnectionException('cURL error 28 for https://customer-api.open-meteo.com/v1/forecast?apikey='.self::KEY);
        });
        Log::spy();
        Places::collect();
        $this->assertSame(1, Fetching::run());

        for ($i = 1; $i <= 5; $i++) {
            $this->travel($i === 1 ? 7 * 60 : 11)->minutes();
            Places::collect();
            $this->assertSame(0, Fetching::run());
            $this->assertSame(0, Fetching::run(), 'The same place is not asked again at once');
        }

        $row = Services::row('open_meteo');
        $this->assertTrue($row->isPaused());
        $this->assertSame('no_answer', $row->last_error);
        $this->assertSame(5, Services::callsToday('open_meteo')['failed']);
        $news = Notification::query()->where('type', 'weather.trouble')->where('channel', Notification::IN_APP)->get();
        $this->assertSame([$admin->id], $news->pluck('user_id')->all(), 'Only who may change it');
        $this->assertNoKey($news->toJson());

        $f = Forecasts::forBusiness($farm);
        $this->assertCount(3, $f->days);
        $this->assertFalse($f->stale);
        $this->travel(5)->hours();
        $this->assertTrue(Forecasts::forBusiness($farm)->stale);

        // The pause is over; now nobody answers at all. The message of that fault holds the address with the key.
        Places::collect();
        $this->assertSame(0, Fetching::run());
        Log::shouldHaveReceived('warning')->withArgs(function (string $text, array $with = []) {
            $this->assertNoKey($text.json_encode($with));

            return true;
        });
        $this->travel(3)->days();
        $this->assertNull(Forecasts::forBusiness($farm), 'Nothing known about today any more');
    }

    public function test_a_refused_key_pauses_at_once(): void
    {
        $this->farm();
        $this->serviceOn();
        Http::fake(['*' => Http::response(['error' => true], 401)]);
        Places::collect();
        Fetching::run();
        $this->assertTrue(Services::row('open_meteo')->isPaused());
        $this->assertSame('key_refused', Services::row('open_meteo')->last_error);
        $this->travel(20)->minutes();
        Places::collect();
        Fetching::run();
        Http::assertSentCount(1);
        // A new key clears the pause.
        Services::save('open_meteo', true, 'another-key-999', false);
        $this->assertFalse(Services::row('open_meteo')->isPaused());
    }

    public function test_nonsense_is_not_kept(): void
    {
        $farm = $this->farm();
        $this->serviceOn();
        $good = $this->openMeteo([[0, 999, 'x', -4, 180, null, 50]]);
        Http::fakeSequence()->push(['daily' => 'no'])->push([])->push($good);
        for ($i = 0; $i < 3; $i++) {
            Places::collect();
            Fetching::run();
            $this->travel(11)->minutes();
        }
        $this->assertSame('odd_answer', Services::row('open_meteo')->last_error);
        $this->assertEquals([new DayForecast('2026-12-20', null, null, null, null, null, 50, 'clear')], Forecasts::forBusiness($farm)->days);
    }

    public function test_never_more_calls_a_day_than_allowed(): void
    {
        $farm = $this->farm();
        $this->plot($farm, 'দূরের জমি', $this->bogura);
        $this->signInAdmin();
        $this->serviceOn();
        WeatherSettings::save(['calls_a_day' => 1]);
        Http::fake(['*' => Http::response($this->openMeteo())]);
        Places::collect();
        $this->assertSame(1, Fetching::run());
        $this->travel(1)->minutes();
        $this->assertSame(0, Fetching::run());
        Http::assertSentCount(1);
        $this->assertSame(1, Notification::query()->where('type', 'weather.trouble')->where('channel', Notification::IN_APP)->count(), 'Told once a day');
        $this->assertFalse(Services::row('open_meteo')->isPaused());
        $this->travelTo(CarbonImmutable::parse('2026-12-21 00:05', 'Asia/Dhaka'));
        Places::collect();
        $this->assertSame(1, Fetching::run(), 'A new day');
        $this->assertSame(2, WeatherPlace::query()->whereNotNull('fetched_at')->count());
    }

    public function test_the_forecast_of_each_day_stays_as_it_was_told(): void
    {
        $farm = $this->farm();
        $this->serviceOn();
        $dry = [0, 28, 17, 0, 10, 5, 60];
        $told = [[$dry, [61, 28, 17, 12, 70, 5, 60], $dry], [[61, 28, 17, 4, 40, 5, 60], $dry], [$dry]];
        Http::fake(function () use (&$told) {
            return Http::response($this->openMeteo(array_shift($told)));
        });
        for ($i = 0; $i < 3; $i++) {
            Places::collect();
            $this->assertSame(1, Fetching::run());
            $this->travel(1)->days();
            $farm->owner->forceFill(['last_login_at' => now()])->save();
        }
        // Today is 23 December. What was told on the 21st about the 21st counts for that day, not the 12 mm told a day before.
        $past = Forecasts::past(Places::ofBusiness($farm), 7);
        $this->assertSame(['2026-12-22' => 0.0, '2026-12-21' => 4.0, '2026-12-20' => 0.0], $past->mapWithKeys(fn (DayForecast $d) => [$d->date => $d->rain_mm])->all());
        $this->assertSame(12.0, WeatherDay::query()->where('day', '2026-12-21')->where('told_on', '2026-12-20')->first()->rain_mm, 'What had been said before is still there');

        $this->travel(40)->days();
        $this->assertSame(1, Fetching::purge(), 'Of old days only the last two tellings stay');
        $this->travel(13)->months();
        Fetching::purge();
        $this->assertSame([0, 0], [WeatherDay::query()->count(), DB::table('weather_calls')->count()]);
    }
}
