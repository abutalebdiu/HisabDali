<?php

namespace App\Modules\CropAlerts\Tests;

use App\Models\Unit;
use App\Modules\Categories\Database\Seeders\ProductCategorySeeder;
use App\Modules\CropAlerts\Models\CropAlert;
use App\Modules\CropAlerts\Models\CropAlertRound;
use App\Modules\CropAlerts\Support\Alerts;
use App\Modules\CropCycles\Database\Seeders\CropTaskTemplateSeeder;
use App\Modules\Harvests\Support\HarvestService;
use App\Modules\Stock\Support\Stores;
use App\Modules\Weather\Support\WeatherSettings;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/** M28.02 What is told, rule by rule, with made-up forecasts. Added by hand (batch 25). */
class AlertLookTest extends TestCase
{
    use CropAlertTestSetup, RefreshDatabase;

    public function test_work_of_tomorrow_that_rain_is_against_comes_with_a_better_day(): void
    {
        $this->work($this->cycle(), 'ইউরিয়া দিন', 'pesticide', '2026-12-25');
        $this->weather(['2026-12-25' => self::RAINY]);
        $this->assertTrue(Alerts::look($this->business, 'evening'));
        $this->assertSame([['task', 'weather', 2, '2026-12-25']], $this->kept());
        $this->assertSame(['সামনের জমির কাজ | কাল: ইউরিয়া দিন (আলু, উত্তরের জমি)। বৃষ্টির সম্ভাবনা ৭০%, ওষুধ ধুয়ে যেতে পারে। পরশু করলে ভালো।'], $this->told());
    }

    public function test_without_weather_the_calendar_speaks_alone(): void
    {
        $this->work($this->cycle(), 'ইউরিয়া দিন', 'fertilizer', '2026-12-25');
        // Two days away, nothing against it: not yet.
        $this->work($this->cycle(), 'সেচ দিন', 'irrigation', '2026-12-26');
        $this->assertTrue(Alerts::look($this->business, 'evening'));
        $this->assertSame(['সামনের জমির কাজ | কাল: ইউরিয়া দিন (আলু, উত্তরের জমি)।'], $this->told());
        $this->assertSame([['task', 'due', 0, '2026-12-25']], $this->kept());
    }

    public function test_an_old_forecast_is_not_used(): void
    {
        $this->work($this->cycle(), 'ইউরিয়া দিন', 'pesticide', '2026-12-25');
        $this->weather(['2026-12-25' => self::STORM], CarbonImmutable::now()->subHours(30), true);
        Alerts::look($this->business, 'evening');
        $this->assertSame([['task', 'due', 0, '2026-12-25']], $this->kept());
    }

    public function test_bad_weather_is_told_ahead_again_only_when_worse_and_always_the_evening_before(): void
    {
        $this->work($this->cycle(), 'স্প্রে করুন', 'pesticide', '2026-12-27');
        $windy = ['wind_kmh' => (float) WeatherSettings::get('wind_care') + 1];
        $this->weather(['2026-12-27' => $windy]);
        Alerts::look($this->business, 'evening');
        $this->assertSame([['task', 'weather', 1, '2026-12-27']], $this->kept());

        $this->clockAt('2026-12-25 18:12');
        Alerts::look($this->business, 'evening');
        $this->assertCount(1, $this->kept());

        $this->clockAt('2026-12-26 18:12');
        $this->weather(['2026-12-27' => self::RAINY]);
        Alerts::look($this->business, 'evening');
        $this->assertSame([['task', 'weather', 1, '2026-12-27'], ['task', 'weather', 2, '2026-12-27']], $this->kept());
        // The older word is not open any more.
        $this->assertSame(['seen', 'new'], CropAlert::query()->orderBy('created_at')->pluck('state')->all());
    }

    public function test_done_skipped_and_other_peoples_work_and_finished_crops_are_left_out(): void
    {
        $this->work($this->cycle(), 'হয়ে গেছে', 'fertilizer', '2026-12-25', 'done');
        $this->work($this->cycle(), 'বাদ', 'fertilizer', '2026-12-25', 'skipped');
        $this->work($this->cycle('potato', ['status' => 'completed']), 'শেষ', 'fertilizer', '2026-12-25');
        $other = $this->signInOwner('farm')['business'];
        $this->work($this->cycle('potato', [], $this->land('অন্যের জমি', $other), $other), 'অন্যের কাজ', 'fertilizer', '2026-12-25');
        $this->assertFalse(Alerts::look($this->business, 'evening'));
        $this->assertSame([], $this->kept());
    }

    public function test_a_storm_before_the_harvest_is_told_once_for_the_ripe_crop_and_once_for_the_others(): void
    {
        $this->cycle('rice', ['status' => 'harvesting']);
        $this->cycle('potato', [], $this->land('বিলের জমি'));
        $this->cycle('mustard', [], $this->land('পুবের জমি'));
        $this->weather(['2026-12-25' => self::STORM, '2026-12-26' => self::STORM]);
        Alerts::look($this->business, 'evening');
        $this->assertSame([['danger', 'harvest_rain', 2, '2026-12-25'], ['danger', 'storm', 2, '2026-12-25']], $this->kept());
        $body = $this->told()[0];
        $this->assertStringStartsWith('আবহাওয়ার বিপদের খবর | কাল থেকে পরশু ঝড় বা বজ্রসহ বৃষ্টি হতে পারে। কাটার সময় হয়েছে: ধান (উত্তরের জমি)।', $body);
        $this->assertStringContainsString('জমিতে আছে: আলু (বিলের জমি), সরিষা (পুবের জমি)।', $body);

        // The next evening nothing is new.
        $this->clockAt('2026-12-25 18:12');
        $this->assertFalse(Alerts::look($this->business, 'evening'));
        $this->assertCount(2, $this->kept());
    }

    public function test_a_harvest_that_lies_to_dry_is_told_of_rain_also_when_the_crop_is_over(): void
    {
        $this->seed(ProductCategorySeeder::class);
        $rice = $this->cycle('rice');
        $potato = $this->cycle('potato');

        foreach ([$rice, $potato] as $cycle) {
            HarvestService::create($this->business, ['operation_id' => $cycle->getKey(), 'line_role' => 'main', 'qty' => '5', 'unit_id' => Unit::query()->where('key', 'kg')->value('id'), 'store_id' => Stores::ensureDefault($this->business)->id, 'harvested_on' => '2026-12-22'], userId: $this->user->getKey());
            $cycle->forceFill(['status' => 'completed'])->save();
        }

        $this->weather(['2026-12-25' => self::RAINY]);
        Alerts::look($this->business, 'evening');
        $this->assertSame([['danger', 'drying_rain', 2, '2026-12-25']], $this->kept());
        $this->assertStringContainsString('ঢেকে রাখুন বা ঘরে তুলুন: ধান (উত্তরের জমি)।', $this->told()[0]);
    }

    public function test_cold_and_fog_for_potato_and_the_seedbed_of_boro_but_not_for_planted_rice(): void
    {
        $cold = ['min' => (float) WeatherSettings::get('cold') - 1];
        $this->cycle('potato');
        $this->cycle('mustard');
        $this->cycle('rice', ['starts_on' => '2026-12-10'], $this->land('বীজতলা'));
        $planted = $this->cycle('rice', ['starts_on' => '2026-11-20'], $this->land('রোয়া জমি'));
        DB::table('activities')->insert(['id' => (string) Str::uuid7(), 'business_id' => $this->business->getKey(), 'operation_id' => $planted->getKey(), 'activity_type' => 'transplanting', 'done_on' => '2026-12-20', 'status' => 'done', 'created_at' => now(), 'updated_at' => now()]);
        $this->weather(['2026-12-25' => $cold, '2026-12-26' => $cold]);
        Alerts::look($this->business, 'evening');
        $this->assertSame([['danger', 'cold', 2, '2026-12-25'], ['danger', 'seedbed_cold', 2, '2026-12-25']], $this->kept());
        $this->assertStringContainsString('ধান (বীজতলা)', $this->told()[0]);
        $this->assertStringNotContainsString('রোয়া জমি', $this->told()[0]);

        // A long cold spell is not told every evening, but again after three days.
        foreach (['2026-12-25' => 2, '2026-12-26' => 2, '2026-12-27' => 4] as $day => $count) {
            $this->clockAt($day.' 18:12');
            $this->weather(array_fill_keys(['2026-12-26', '2026-12-27', '2026-12-28', '2026-12-29'], $cold));
            Alerts::look($this->business, 'evening');
            $this->assertCount($count, $this->kept(), $day);
        }

        $this->clockAt('2026-12-31 18:12');
        $this->weather(['2027-01-01' => ['code' => 'fog']]);
        Alerts::look($this->business, 'evening');
        $this->assertSame(['danger', 'cold', 2, '2027-01-01'], $this->kept()[4]);
        $this->assertCount(5, $this->kept());
    }

    public function test_heat_only_for_rice_that_may_be_in_flower_and_only_as_a_look(): void
    {
        $hot = ['max' => (float) WeatherSettings::get('heat') + 1];
        $this->cycle('rice', ['planned_end_on' => '2027-01-23']);
        $this->cycle('rice', ['planned_end_on' => '2027-03-30'], $this->land('পরের জমি'));
        $this->weather(['2026-12-25' => $hot]);
        Alerts::look($this->business, 'evening');
        $this->assertSame([['danger', 'heat_flower', 2, '2026-12-25']], $this->kept());
        $this->assertStringContainsString('জমিতে পানি আছে কি না দেখে নিন: ধান (উত্তরের জমি)।', $this->told()[0]);
    }

    public function test_work_nobody_wrote_down_is_told_once_and_not_when_a_later_one_was_done(): void
    {
        $this->work($this->cycle(), 'আগাছা পরিষ্কার করুন', 'weeding', '2026-12-20', 'missed');
        $this->work($this->cycle(), 'এখনো সময় আছে', 'weeding', '2026-12-23');
        $this->work($this->cycle(), 'অনেক পুরোনো', 'weeding', '2026-12-05', 'missed');
        $water = $this->work($this->cycle(), 'সেচ দিন', 'irrigation', '2026-12-19', 'missed');
        DB::table('schedule_occurrences')->insert(['id' => (string) Str::uuid7(), 'business_id' => $this->business->getKey(), 'schedule_id' => $water->schedule_id, 'due_on' => '2026-12-22', 'status' => 'done', 'created_at' => now(), 'updated_at' => now()]);
        Alerts::look($this->business, 'evening');
        $this->assertSame([['late', 'late', 1, '2026-12-20']], $this->kept());
        $this->assertStringContainsString('আগাছা পরিষ্কার করুন (আলু, উত্তরের জমি): রবিবার ২০-১২ করার কথা ছিল', $this->told()[0]);
        $this->clockAt('2026-12-25 18:12');
        Alerts::look($this->business, 'evening');
        $this->assertCount(1, $this->kept());
    }

    public function test_a_crop_without_a_list_only_where_there_is_one_to_offer(): void
    {
        $this->cycle('potato', ['starts_on' => '2026-12-10']);
        $this->assertFalse(Alerts::look($this->business, 'evening'));
        $this->seed(CropTaskTemplateSeeder::class);
        CropAlertRound::query()->delete();
        $this->cycle('potato', ['starts_on' => '2026-12-22']);
        $this->work($this->cycle('potato', ['starts_on' => '2026-12-10']), 'সেচ দিন', 'irrigation', '2027-01-20');
        $this->assertTrue(Alerts::look($this->business, 'evening'));
        $this->assertSame([['no_list', 'started', 1, '2026-12-24']], $this->kept());
        $this->assertStringContainsString('কাজের তালিকা দেওয়া হয়নি', $this->told()[0]);
    }
}
