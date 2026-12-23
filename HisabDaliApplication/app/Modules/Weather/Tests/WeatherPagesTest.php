<?php

namespace App\Modules\Weather\Tests;

use App\Models\Business;
use App\Models\BusinessModule;
use App\Models\Operation;
use App\Models\RolePermission;
use App\Models\Upazila;
use App\Modules\Weather\Models\WeatherPlace;
use App\Modules\Weather\Support\Fetching;
use App\Modules\Weather\Support\Places;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/** M28.01 The farmer's page, the line on a crop cycle and the dashboard card: what each says with and without news, whose places it shows, and that it never waits for the service. Added by hand (batch 25). */
class WeatherPagesTest extends TestCase
{
    use WeatherTestSetup;

    /** @var list<array<int, mixed>>|null */
    private ?array $told = null;

    private function page(array $query = []): TestResponse
    {
        $this->freshAccess();

        return $this->get(route('panel.weather.index', $query))->assertOk();
    }

    private function fetched(array $days = [[2, 28.4, 17.2, 0, 10, 9.4, 70], [95, 27.1, 18.9, 31.5, 80, 28.8, 88], [65, 25, 18, 52, 90, 20, 95]]): void
    {
        // The first fake answers for the whole test; it reads the days anew each time.
        $this->told === null && Http::fake(fn () => Http::response($this->openMeteo($this->told)));
        $this->told = $days;
        Places::collect();
        Fetching::run();
    }

    public function test_the_page_before_and_after_the_first_news(): void
    {
        $this->farm();
        $this->page()->assertSee('আবহাওয়ার খবর এখনো চালু হয়নি')->assertDontSee('অন্য জেলা দেখুন');
        $this->assertSame(0, WeatherPlace::query()->count());

        $this->serviceOn();
        // Nothing is there: the page wishes for it and asks nobody itself (a stray request would fail the test).
        $this->page()->assertSee('পূর্বাভাস আনা হচ্ছে')->assertSee('সাভার, ঢাকা');
        $this->assertNotNull(WeatherPlace::query()->sole()->wanted_at);

        Http::fake(['*' => Http::response($this->openMeteo())]);
        $this->assertSame(1, Fetching::run(), 'The wish is enough, without the hourly list');
        $this->page()->assertSeeInOrder(['সাভার, ঢাকা', '২০-১২-২০২৬', '০৯:০০', 'সাবধান', 'কাল:', 'মেঘলা', 'সর্বনিম্ন ১৭°, সর্বোচ্চ ২৮°', '১০%', 'আজ কী করা ভালো', 'স্প্রে করা', 'করা যায়', 'কাল', 'না করাই ভালো', 'ঝড় বা বজ্রপাত', 'সামনের দিনগুলো', '৮০%', '৩২ মিমি', 'এটা পূর্বাভাস, ভুল হতে পারে', 'সংকেত', 'অন্য জেলা দেখুন', 'তথ্যের উৎস', 'Open-Meteo.com, CC BY 4.0'])
            ->assertSee('https://open-meteo.com/', false)->assertDontSee('নমুনা')->assertDontSee(self::KEY)->assertDontSee('জেলা সদরের পূর্বাভাস');
    }

    public function test_in_english_with_no_missing_words(): void
    {
        $farm = $this->farm();
        $this->plot($farm, 'North field', $this->bogura);
        $this->serviceOn();
        $this->fetched([[45, 40, 9, 0, 10, 65, 70], [95, 27.1, 18.9, 31.5, 80, 28.8, 88], [65, 25, 18, 52, 90, 20, 95], [0, 39, 20, null, null, null, null]]);
        app()->setLocale('en');
        $this->withSession(['locale' => 'en']);
        foreach ([[], ['place' => 'd:'.$this->bogura->id], ['district' => 'bogura'], ['district' => 'dhaka']] as $query) {
            $html = $this->withHeader('Accept-Language', 'en')->page($query)->getContent();
            $main = strip_tags(substr($html, (int) strpos($html, '<main')));
            $this->assertDoesNotMatchRegularExpression('/\bweather\.[a-z_]+|:(min|max|rain|wind|place|name|value|chance)\b/', $main);
        }
    }

    public function test_tabs_of_plots_elsewhere_and_another_district(): void
    {
        $farm = $this->farm();
        $this->plot($farm, 'বাড়ির জমি', $this->dhaka, $this->savar);
        $this->plot($farm, 'উত্তরের জমি', $this->bogura);
        $sold = $this->plot($farm, 'পুরোনো জমি', $this->bogura, Upazila::query()->create(['district_id' => $this->bogura->id, 'name_bn' => 'বিক্রিপুর', 'name_en' => 'Bikripur', 'lat' => '24.66', 'lng' => '89.42']));
        $sold->forceFill(['status' => 'retired'])->save();
        $this->serviceOn();
        $this->fetched();
        $this->page()->assertSee('আমার এলাকা')->assertSee('বগুড়া জেলা')->assertDontSee('বিক্রিপুর');
        $this->page(['place' => 'd:'.$this->bogura->id])->assertSee('এখানে আছে: উত্তরের জমি')->assertSee('জেলা সদরের পূর্বাভাস');
        $this->page(['place' => 'u:somebody'])->assertSee('সাভার, ঢাকা');
        $this->page(['district' => 'bogura'])->assertSee('আমার এলাকায় ফিরুন')->assertDontSee('উত্তরের জমি');
        $this->page(['district' => "x' or 1=1"])->assertSee('সাভার, ঢাকা');
    }

    public function test_another_farm_sees_none_of_our_plots(): void
    {
        $this->plot($this->farm(), 'গোপন জমি', $this->bogura);
        $this->farm();
        $this->serviceOn();
        $this->page(['place' => 'd:'.$this->bogura->id])->assertDontSee('গোপন জমি')->assertDontSee('বগুড়া জেলা');
    }

    public function test_old_news_say_so_and_a_pause_too(): void
    {
        $this->farm();
        $this->serviceOn();
        $this->fetched();
        $this->travel(13)->hours();
        $this->page()->assertSee('পুরোনো')->assertSee('নতুন খবর এখন আনা যাচ্ছে না');
        DB::table('weather_days')->delete();
        DB::table('weather_services')->update(['paused_until' => now()->addHour()]);
        $this->page()->assertSee('এখন পূর্বাভাস আনা যাচ্ছে না');
    }

    public function test_who_may_not_see_it(): void
    {
        $farm = $this->farm();
        $this->serviceOn();
        BusinessModule::query()->where('business_id', $farm->id)->where('module', 'M28')->update(['enabled' => false]);
        $this->freshAccess();
        $this->assertContains($this->get(route('panel.weather.index'))->getStatusCode(), [302, 403, 404]);
        BusinessModule::query()->where('business_id', $farm->id)->where('module', 'M28')->update(['enabled' => true]);
        // Who writes for the farm sees the weather; a role without the right does not.
        $this->signInStaff($farm, 'data_entry');
        $this->get(route('panel.weather.index'))->assertOk();
        RolePermission::query()->where('permission', 'agri.weather.forecast.view')->delete();
        $this->freshAccess();
        $this->get(route('panel.weather.index'))->assertForbidden();
    }

    public function test_the_line_on_a_crop_cycle_and_the_card(): void
    {
        $farm = $this->farm();
        $cycle = $this->cycle($farm);
        $url = route('panel.crop_cycles.show', $cycle);
        $this->freshAccess();
        $this->get($url)->assertOk()->assertDontSee('মিমি বৃষ্টি');
        $this->serviceOn();
        $this->fetched([[61, 28, 17, 6, 70, 5, 60], [61, 28, 17, 12, 70, 5, 60], [0, 28, 17, 0, 10, 5, 60]]);
        $this->travel(1)->days();
        $this->freshAccess();
        // Told yesterday about yesterday: 6 mm. The news is a day old, so nothing is said about the days ahead.
        $this->get($url)->assertOk()->assertSee('গত ১ দিনে প্রায় ৬ মিমি বৃষ্টির কথা বলা ছিল (মাপা নয়)')->assertDontSee('সামনের ৩ দিনে');
        $this->fetched([[61, 28, 17, 6, 70, 5, 60]] + array_fill(0, 3, [61, 28, 17, 4, 70, 5, 60]));
        $this->freshAccess();
        $this->get($url)->assertSee('সামনের ৩ দিনে প্রায় ১৪ মিমি');

        $this->freshAccess();
        $this->get(route('panel.home'))->assertOk()->assertSee('আজ: বৃষ্টি, ১৭° থেকে ২৮°')->assertSee('বৃষ্টির সম্ভাবনা ৭০%');
        $cycle->forceFill(['status' => 'completed'])->save();
        $this->freshAccess();
        $this->get($url)->assertDontSee('মিমি বৃষ্টি');
    }

    private function cycle(Business $farm): Operation
    {
        $op = new Operation;
        $op->forceFill(['business_id' => $farm->id, 'operation_type' => 'crop_cycle', 'code' => 'CC-1', 'title' => 'আলু', 'status' => 'active', 'starts_on' => '2026-11-20', 'asset_id' => $this->plot($farm, 'মাঠ')->id])->save();

        return $op;
    }
}
