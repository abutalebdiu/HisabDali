<?php

namespace App\Modules\Weather\Tests;

use App\Models\Setting;
use App\Modules\Weather\Database\Seeders\WeatherDemoSeeder;
use App\Modules\Weather\Models\WeatherService;
use App\Modules\Weather\Support\Fetching;
use App\Modules\Weather\Support\Forecasts;
use App\Modules\Weather\Support\Places;
use App\Modules\Weather\Support\Services;
use App\Modules\Weather\Support\WeatherSettings;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/** M28.01 The admin's page: the switch needs a key, the key is never shown again, the test, the limits with Bangla digits, who may do what. Added by hand (batch 25). */
class WeatherAdminTest extends TestCase
{
    use WeatherTestSetup;

    private const HOME = '/admin/weather';

    public function test_it_cannot_be_on_without_a_key_and_the_key_is_never_shown(): void
    {
        $this->signInAdmin(['operations']);
        $this->get(self::HOME)->assertOk()->assertSee('চাবি নেই')->assertSee('এখনো কোনো জায়গা নেই');
        $this->put(route('admin.weather.service'), ['service' => 'open_meteo', 'on' => 1])->assertSessionHasErrors('api_key');
        $this->assertFalse(Services::isOn());

        $this->put(route('admin.weather.service'), ['service' => 'open_meteo', 'on' => 1, 'api_key' => '  '.self::KEY.' '])->assertSessionHasNoErrors()->assertRedirect(route('admin.weather.index'));
        $this->assertTrue(Services::isOn());
        $this->assertNoKey((string) DB::table('weather_services')->value('api_key'));
        $this->assertNoKey(WeatherService::query()->sole()->toJson());
        $this->get(self::HOME)->assertOk()->assertSee('চাবি দেওয়া আছে')->assertDontSee(self::KEY);
        $log = DB::table('audit_logs')->where('event', 'like', 'platform.weather.%')->get();
        $this->assertSame(['platform.weather.key.saved', 'platform.weather.settings.updated'], $log->pluck('event')->sort()->values()->all());
        $this->assertNoKey($log->toJson());

        // Saved again with an empty key: the old one stays.
        $this->put(route('admin.weather.service'), ['service' => 'open_meteo', 'on' => 1])->assertSessionHasNoErrors();
        $this->assertTrue(Services::hasKey('open_meteo'));
        // Another service has a key of its own.
        $this->put(route('admin.weather.service'), ['service' => 'openweather', 'on' => 1])->assertSessionHasErrors('api_key');
        $this->assertSame('open_meteo', Services::chosen());
        // Deleting the key while it is on is refused as a whole; with the switch off it goes.
        $this->put(route('admin.weather.service'), ['service' => 'open_meteo', 'on' => 1, 'forget' => 1])->assertSessionHasErrors('api_key');
        $this->assertTrue(Services::hasKey('open_meteo'));
        $this->put(route('admin.weather.service'), ['service' => 'open_meteo', 'forget' => 1])->assertSessionHasNoErrors();
        $this->assertFalse(Services::hasKey('open_meteo'));
        $this->assertFalse(Services::isOn());
    }

    public function test_a_wrong_key_is_not_kept_in_the_session(): void
    {
        $this->signInAdmin();
        $this->put(route('admin.weather.service'), ['service' => 'open_meteo', 'on' => 1, 'api_key' => self::KEY.' with a sentence'])->assertSessionHasErrors('api_key');
        $this->assertNoKey(json_encode(session()->all()));
        $this->put(route('admin.weather.service'), ['service' => 'nobody', 'api_key' => self::KEY])->assertSessionHasErrors('service');
        $this->assertNoKey(json_encode(session()->all()));
        $this->assertSame(0, WeatherService::query()->count());
    }

    public function test_the_made_up_service_is_not_for_the_live_site(): void
    {
        $this->serviceOn('fake');
        $this->assertTrue(Services::isOn());
        $this->app['env'] = 'production';
        $this->assertFalse(Services::isOn());
        $this->assertSame(['open_meteo', 'openweather'], Services::choices());
        $this->app['env'] = 'testing';
    }

    public function test_the_key_is_tried_once_without_switching_on(): void
    {
        $this->signInAdmin();
        Services::save('open_meteo', false, self::KEY, false);
        Http::fakeSequence()->push($this->openMeteo())->push(['reason' => self::KEY], 403)->push('gone', 500);
        $this->post(route('admin.weather.test'), ['service' => 'open_meteo'])->assertSessionHas('success', fn (string $s) => str_contains($s, 'মেঘলা, ১৭° থেকে ২৮°'));
        $this->post(route('admin.weather.test'))->assertSessionHas('error', fn (string $s) => str_contains($s, 'চাবি নেয়নি') && ! str_contains($s, self::KEY));
        $this->post(route('admin.weather.test'))->assertSessionHas('error');
        $this->assertSame(['calls' => 3, 'failed' => 2, 'refused' => 0], Services::callsToday('open_meteo'));
        $this->assertFalse(Services::row('open_meteo')->isPaused());
        $this->assertSame(0, DB::table('weather_days')->count());
        $this->get(self::HOME)->assertOk()->assertDontSee(self::KEY);
    }

    public function test_the_limits_with_bangla_digits(): void
    {
        $this->signInAdmin();
        $values = array_diff_key(WeatherSettings::all(), WeatherSettings::CHOICE);
        $this->put(route('admin.weather.settings'), ['every_hours' => '৩', 'calls_a_day' => '১,২০০', 'wind_no' => '৩০'] + $values)->assertSessionHasNoErrors();
        $this->assertSame([3, 1200, 30, 0], array_map(WeatherSettings::get(...), ['every_hours', 'calls_a_day', 'wind_no', 'on']));
        $this->assertSame(3, Setting::query()->find(WeatherSettings::KEY)->value['every_hours']);
        $this->put(route('admin.weather.settings'), ['rain_no' => '২০'] + $values)->assertSessionHasErrors('rain_no');
        $this->put(route('admin.weather.settings'), ['every_hours' => '0', 'days' => '40', 'cold' => ''] + $values)->assertSessionHasErrors(['every_hours', 'days', 'cold']);
    }

    public function test_who_may_look_and_who_may_change(): void
    {
        $this->signInAdmin(['content']);
        $this->get(self::HOME)->assertOk()->assertSee('শুধু দেখতে পারবেন')->assertDontSee('name="api_key"', false);
        $this->put(route('admin.weather.service'), ['service' => 'fake', 'on' => 1])->assertForbidden();
        $this->put(route('admin.weather.settings'), [])->assertForbidden();
        $this->post(route('admin.weather.test'))->assertForbidden();
        $this->signInAdmin(['verification']);
        $this->get(self::HOME)->assertForbidden();
        auth('admin')->logout();
        $this->assertNotSame(200, $this->get(self::HOME)->getStatusCode());
    }

    public function test_the_page_in_english_with_places_and_a_fault(): void
    {
        $farm = $this->farm();
        $this->plot($farm, 'ক', $this->bogura);
        $this->serviceOn();
        Http::fakeSequence()->push($this->openMeteo())->push('x', 429);
        Places::collect();
        Fetching::run();
        $this->signInAdmin();
        app()->setLocale('en');
        $html = $this->withSession(['locale' => 'en'])->get(self::HOME)->assertOk()->getContent();
        $main = strip_tags(substr($html, (int) strpos($html, '<main')));
        $this->assertDoesNotMatchRegularExpression('/weather(_admin)?\.[a-z_]+\.|:(count|places|calls|time|why|value)\b/', $main);
        $this->assertStringContainsString('asked too often', $main);
        $this->assertStringContainsString('Paused until', $main);
        $this->assertStringContainsString('about 8 calls a day', $main);
    }

    public function test_the_local_demo(): void
    {
        $farm = $this->farm();
        $farm->forceFill(['name' => 'রহিম খামার'])->save();
        $this->seed(WeatherDemoSeeder::class);
        $this->seed(WeatherDemoSeeder::class);
        $f = Forecasts::forBusiness($farm);
        $this->assertTrue($f->isSample());
        $this->assertCount(8, $f->days);
        $this->freshAccess();
        $this->get(route('panel.weather.index'))->assertOk()->assertSee('নমুনা: বানানো তথ্য');
        // Once a real service is chosen, nothing made-up is shown any more, and the place is asked for again.
        $this->serviceOn();
        $this->assertNull(Forecasts::forBusiness($farm));
        $this->assertSame(1, Fetching::due()->count());
    }
}
