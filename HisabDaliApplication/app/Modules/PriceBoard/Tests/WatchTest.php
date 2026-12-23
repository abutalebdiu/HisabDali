<?php

namespace App\Modules\PriceBoard\Tests;

use App\Models\Membership;
use App\Modules\PriceBoard\Models\PriceWatch;
use App\Modules\PriceBoard\Support\BoardSettings;
use App\Modules\PriceBoard\Support\Watches;
use App\Modules\PriceBoard\Support\WatchNews;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** M29.02 Followed prices and their news. Added by hand (batch 25). */
class WatchTest extends TestCase
{
    use PriceBoardSetup;
    use RefreshDatabase;

    private function follow(array $data = [], $subject = null)
    {
        return $this->post(route('panel.market_prices.watch', $subject ?? $this->rice), $data + ['news_on' => 1, 'percent' => '১০', 'unit' => 'maund']);
    }

    private function day(string $day): void
    {
        Carbon::setTestNow(Carbon::parse($day.' 19:10', 'Asia/Dhaka')->utc());
        $this->freshAccess();
        request()->attributes->remove('reports.access_keys');
    }

    /** @return list<string> */
    private function told(): array
    {
        return DB::table('notifications')->where('type', 'market.price')->where('channel', 'in_app')->where('user_id', $this->user->getKey())->orderBy('created_at')->orderBy('id')->pluck('body')->all();
    }

    public function test_follow_with_bangla_digits_change_and_stop(): void
    {
        $this->price($this->savar, $this->rice, '2026-12-23', 1200);
        $this->follow(['above' => '১,৩০০', 'below' => '১১০০.৫০', 'market' => $this->savar->getKey()])->assertRedirect(route('panel.market_prices.watches'))->assertSessionHas('success');
        $w = PriceWatch::query()->sole();
        $this->assertSame([10, 3250000, 2751250, 3000000, 'wholesale', 'market'], [$w->percent, $w->above_milli, $w->below_milli, $w->seen_milli, $w->seen_kind, $w->seen_area]);
        $this->get('/panel/market_prices/watches')->assertOk()->assertSee('ধান')->assertSee('সাভার হাট')->assertSee('১০% বদলালে')->assertSee('৳১,৩০০')->assertSee('৳১,১০০.৫০');

        // The same place again changes the row; the own area is another one.
        $this->follow(['percent' => '15', 'market' => $this->savar->getKey()])->assertSessionHasNoErrors();
        $this->follow(['market' => ''])->assertSessionHasNoErrors();
        $this->follow(['market' => '', 'percent' => 20])->assertSessionHasNoErrors();
        $this->assertSame([15, 20], PriceWatch::query()->orderBy('percent')->pluck('percent')->all());
        $this->assertNull($w->fresh()->above_milli);

        $this->delete(route('panel.market_prices.unwatch', $w))->assertRedirect();
        $this->assertSame(1, PriceWatch::query()->count());
        // A followed thing stands among the own ones.
        $this->get('/panel/market_prices')->assertSeeInOrder(['আপনার ফসল ও বেছে রাখা', 'ধান']);
    }

    public function test_refusals(): void
    {
        $this->follow(['percent' => '0'])->assertSessionHasErrors('percent');
        $this->follow(['above' => 'abc'])->assertSessionHasErrors('above');
        $this->follow(['above' => '1000', 'below' => '1000'])->assertSessionHasErrors('below');
        $this->follow(['market' => '019b0000-0000-7000-8000-000000000000'])->assertSessionHasErrors('market');
        $this->follow(['unit' => 'litre'])->assertStatus(422);
        $this->assertSame(0, PriceWatch::query()->count());

        BoardSettings::save(['watches_max' => 1]);
        $this->follow()->assertSessionHasNoErrors();
        $this->follow(['unit' => 'kg'], $this->potato)->assertSessionHasErrors('watch');
        $this->assertSame(1, PriceWatch::query()->count());
    }

    public function test_nobody_sees_or_takes_off_what_another_person_follows(): void
    {
        $this->follow();
        $watch = PriceWatch::query()->sole();
        $this->signInStaff($this->business, 'manager');
        $this->get('/panel/market_prices/watches')->assertOk()->assertSee('এখনও কিছু বেছে রাখেননি');
        $this->delete(route('panel.market_prices.unwatch', $watch))->assertNotFound();
        $this->assertSame(1, PriceWatch::query()->count());
    }

    public function test_news_when_the_price_moved_by_the_percent_since_the_known_one(): void
    {
        $this->price($this->savar, $this->rice, '2026-12-23', 1000);
        $this->follow(['market' => $this->savar->getKey()]);
        $this->assertSame(0, WatchNews::run());

        // 6 percent: no news, and the known price stays the first one, so small steps add up.
        $this->day('2026-12-24');
        $this->price($this->savar, $this->rice, '2026-12-24', 1060);
        $this->assertSame(0, WatchNews::run());
        $this->day('2026-12-25');
        $this->price($this->savar, $this->rice, '2026-12-25', 1110);
        $this->assertSame(1, WatchNews::run());
        $this->assertSame(['ধান (সাভার হাট): প্রতি মণ ৳১,১১০, আগের চেয়ে ১১% বেশি।'], $this->told());
        $this->assertSame(0, DB::table('sms_messages')->count());

        // Once a day, also when it moves again.
        $this->price($this->savar, $this->rice, '2026-12-25', 1400);
        $this->assertSame(0, WatchNews::run());
        // The next day it is told, counted from what the person knows.
        $this->day('2026-12-26');
        $this->assertSame(1, WatchNews::run());
        $this->assertStringContainsString('২৬.১% বেশি', $this->told()[1]);
        // A fall.
        $this->day('2026-12-27');
        $this->price($this->savar, $this->rice, '2026-12-27', 1000);
        WatchNews::run();
        $this->assertStringContainsString('২৮.৬% কম', $this->told()[2]);
    }

    public function test_news_when_it_reaches_a_typed_price_once_until_it_was_back(): void
    {
        $this->price($this->savar, $this->rice, '2026-12-23', 1000);
        $this->follow(['percent' => 90, 'above' => '1050', 'below' => '950', 'market' => $this->savar->getKey()]);

        foreach ([['2026-12-24', 1055, 'আপনার লেখা ৳১,০৫০ ছুঁয়েছে'], ['2026-12-25', 1060, null], ['2026-12-26', 1000, null], ['2026-12-27', 1050, 'আপনার লেখা ৳১,০৫০ ছুঁয়েছে'], ['2026-12-28', 940, '৳৯৫০ বা তার নিচে']] as [$day, $taka, $words]) {
            $before = count($this->told());
            $this->day($day);
            $this->price($this->savar, $this->rice, $day, $taka);
            WatchNews::run();
            $this->assertCount($before + ($words === null ? 0 : 1), $this->told(), $day);
            $words === null || $this->assertStringContainsString($words, last($this->told()));
        }
    }

    public function test_a_price_that_stands_there_already_is_said_at_once_and_is_no_news(): void
    {
        $this->price($this->savar, $this->rice, '2026-12-23', 1200);
        $this->follow(['above' => '1100'])->assertSessionHas('success', fn (string $s) => str_contains($s, 'এখনই আপনার লেখা সীমায়'));
        $this->assertTrue(PriceWatch::query()->sole()->above_hit);
        $this->assertSame(0, WatchNews::run());
    }

    public function test_several_prices_come_in_one_notice_old_ones_and_other_areas_are_no_news(): void
    {
        $this->price($this->dhamrai, $this->rice, '2026-12-22', 1000);
        $this->price($this->savar, $this->potato, '2026-12-22', 20);
        $this->follow();
        $this->follow(['unit' => 'kg'], $this->potato);

        // The own upazila has a price now: another area than before, so only the new start.
        $this->day('2026-12-24');
        $this->price($this->savar, $this->rice, '2026-12-24', 1500);
        $this->price($this->savar, $this->potato, '2026-12-24', 25);
        $this->assertSame(1, WatchNews::run());
        $this->assertSame(['আলু (আপনার এলাকা): প্রতি কেজি ৳২৫, আগের চেয়ে ২৫% বেশি।'], $this->told());

        $this->day('2026-12-25');
        $this->price($this->savar, $this->rice, '2026-12-25', 1200);
        $this->price($this->savar, $this->potato, '2026-12-25', 30);
        $this->assertSame(1, WatchNews::run());
        $this->assertStringContainsString('ধান', $this->told()[1]);
        $this->assertStringContainsString('আলু', $this->told()[1]);

        // Told four days ago is too old to be news.
        $this->price($this->savar, $this->potato, '2026-12-25', 60);
        $this->day('2026-12-29');
        $this->assertSame(0, WatchNews::run());
    }

    public function test_no_news_without_the_right_the_membership_or_the_switches(): void
    {
        $this->price($this->savar, $this->rice, '2026-12-22', 1000);
        $this->follow();
        $this->price($this->savar, $this->rice, '2026-12-23', 1300);

        BoardSettings::save(['news_on' => 0]);
        $this->assertSame(0, WatchNews::run());
        BoardSettings::save(['news_on' => 1, 'news_hour' => 8]);
        $this->assertSame(0, WatchNews::hourly());
        Membership::withoutGlobalScope('business')->where('user_id', $this->user->getKey())->update(['status' => 'removed']);
        $this->day('2026-12-24');
        $this->assertSame(0, WatchNews::run());
        Membership::withoutGlobalScope('business')->where('user_id', $this->user->getKey())->update(['status' => Membership::ACTIVE]);
        PriceWatch::query()->update(['news_on' => false]);
        $this->assertSame(0, WatchNews::run());
        PriceWatch::query()->update(['news_on' => true]);
        $this->day('2026-12-24');
        BoardSettings::save(['news_hour' => 19]);
        $this->assertSame(1, WatchNews::hourly());

        Watches::forget((string) $this->user->getKey());
        $this->assertSame(0, PriceWatch::query()->count());
    }
}
