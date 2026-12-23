<?php

namespace App\Modules\DailyDeposits\Tests;

use App\Models\Business;
use App\Models\User;
use App\Modules\DailyDeposits\Models\DailyDay;
use App\Modules\DailyDeposits\Models\DailyDeposit;
use App\Modules\DailyDeposits\Support\Arrears;
use App\Modules\DailyDeposits\Support\ArrearsList;
use App\Modules\DailyDeposits\Support\DayBook;
use App\Modules\DailyDeposits\Support\Deposits;
use App\Modules\DailyDeposits\Support\DriverMoney;
use App\Modules\DailyDeposits\Support\EveningNews;
use App\Modules\Drivers\Models\Driver;
use App\Modules\Ledger\Support\Posting;
use App\Modules\Notifications\Models\Notification;
use App\Modules\Parties\Models\Party;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/** M38.03 What goes on to the next day, which days it is from, and the notice of the evening. Added by hand (batch 22). */
class ArrearsTest extends TestCase
{
    use DailyTestSetup, RefreshDatabase;

    /** @return array<string, int> day => paisa still owed */
    private function days(Business $business, Driver $driver, ?string $day = null): array
    {
        $out = [];

        foreach (Arrears::of((string) $business->id, [(string) $driver->party_id], $day)[(string) $driver->party_id] ?? [] as $part) {
            $out[$part['day']] = ($out[$part['day']] ?? 0) + $part['left'];
        }

        return $out;
    }

    private function old(Business $business, Driver $driver, int $paisa, string $day): DailyDeposit
    {
        return Deposits::old($business->fresh(), $driver->party, $day, $paisa, (string) Deposits::accounts((string) $business->id)->first()->id, (string) Str::uuid(), (string) $business->owner_id, 'পরীক্ষা');
    }

    public function test_money_pays_the_oldest_day_first_to_the_paisa(): void
    {
        [, $business, $driver] = $this->ready();
        $this->clockAt('2026-12-26 12:00');
        DayBook::run();
        $this->assertSame(['2026-12-23' => 70000, '2026-12-24' => 70000, '2026-12-25' => 70000, '2026-12-26' => 70000], $this->days($business, $driver));

        // 700.50: the first day whole, half a taka of the second.
        $deposit = $this->old($business, $driver, 70050, '2026-12-26');
        $this->assertSame(['2026-12-24' => 69950, '2026-12-25' => 70000, '2026-12-26' => 70000], $this->days($business, $driver));
        // As it stood before that money came.
        $this->assertSame(['2026-12-23' => 70000, '2026-12-24' => 70000, '2026-12-25' => 70000], $this->days($business, $driver, '2026-12-25'));
        $this->assertSame([], $this->days($business, $driver, '2026-12-22'));

        // Taken back: as before. All and 300 more: nothing owed, and the next day costs 400.
        Deposits::reverse($business, $deposit, 'ভুল অঙ্ক লেখা হয়েছিল', (string) $business->owner_id);
        $this->assertSame(280000, array_sum($this->days($business, $driver)));
        $this->old($business, $driver, 310000, '2026-12-26');
        $this->assertSame([[], -30000], [$this->days($business, $driver), $this->owes($business, $driver)]);
        $this->clockAt('2026-12-27 07:00');
        DayBook::run();
        $this->assertSame(['2026-12-27' => 40000], $this->days($business, $driver));

        // A due taken back in the middle is out, whatever was paid.
        $this->clockAt('2026-12-28 07:00');
        DayBook::run();
        DayBook::stood($business->fresh(), $this->row($business, '2026-12-27'), 'repair', null, (string) $business->owner_id, 'পরে জানলাম');
        $this->assertSame([['2026-12-28' => 40000], 40000], [$this->days($business, $driver), $this->owes($business, $driver)]);
    }

    public function test_an_opening_balance_counts_and_the_words_say_which_days(): void
    {
        [, $business, $driver] = $this->ready();
        Posting::post($business, '2026-12-20', ['1100' => ['debit' => 50000, 'party_id' => (string) $driver->party_id], '3030' => ['credit' => 50000]], ['type' => 'test', 'id' => (string) Str::uuid()]);
        $this->clockAt('2026-12-25 12:00');
        DayBook::run();
        $parts = Arrears::of((string) $business->id, [(string) $driver->party_id])[(string) $driver->party_id];
        $this->assertSame([null, 50000], [$parts[0]['row'], $parts[0]['left']]);
        app()->setLocale('bn');
        $this->assertSame('৩ দিনের বাকি: ২৩, ২৪, ২৫ ডিসেম্বর; অন্য লেনদেনের বাকি ৳৫০০.০০', Arrears::words($parts));
        app()->setLocale('en');
        $this->assertSame('From 3 days: 23, 24, 25 December; from other entries ৳500.00', Arrears::words($parts));
        $this->clockAt('2027-01-02 12:00');
        app()->setLocale('bn');
        $this->assertSame('৩১ ডিসেম্বর ২০২৬, ১, ২ জানুয়ারি', Arrears::dates(['2026-12-31', '2027-01-01', '2027-01-02']));
        $this->get(route('panel.daily_deposits.driver', $driver))->assertOk()->assertSee('কোন কোন দিনের বাকি')->assertSee('অন্য লেনদেন');
    }

    public function test_the_parts_always_add_up_to_the_books(): void
    {
        [, $business, $driver] = $this->ready(533);
        mt_srand(22);

        for ($d = 24; $d <= 31; $d++) {
            $this->clockAt("2026-12-{$d} 12:00");
            DayBook::run();
            $made = $this->old($business, $driver, mt_rand(1, 90000), "2026-12-{$d}");
            mt_rand(0, 3) === 0 && Deposits::reverse($business, $made, 'ভুল অঙ্ক লেখা হয়েছিল', (string) $business->owner_id);

            foreach (['2026-12-24', "2026-12-{$d}", null] as $day) {
                $owed = $day === null ? $this->owes($business, $driver) : DriverMoney::before((string) $business->id, [(string) $driver->party_id], date('Y-m-d', strtotime($day.' +1 day')))[(string) $driver->party_id];
                $this->assertSame(max(0, $owed), array_sum($this->days($business, $driver, $day)), $d.' '.$day);
            }
        }
    }

    /** @return array{0: User, 1: Business, 2: array<string, Driver>} nothing, part, all, what he brings, stood, ahead */
    private function six(): array
    {
        $this->clockAt(self::DAY.' 12:00');
        [$user, $business] = $this->owner();
        $d = [];

        foreach (['none' => 'রহিম', 'part' => 'করিম', 'all' => 'জব্বার', 'var' => 'সালাম', 'stood' => 'বরকত', 'ahead' => 'শফিক'] as $key => $name) {
            $d[$key] = $this->driver($business, $name);
            $duty = $this->duty($business, $this->vehicle($business, 'ঢাকা থ ১১-111'.count($d)), $d[$key]);
            $this->target($business, $duty, $key === 'var' ? null : 700, self::DAY, $key === 'var' ? ['mode' => 'variable'] : []);
        }

        $this->pay($this->row($business, self::DAY, $d['part']), '450');
        $this->pay($this->row($business, self::DAY, $d['all']), '700');
        $this->pay($this->row($business, self::DAY, $d['ahead']), '1500');
        $stood = $this->row($business, self::DAY, $d['stood']);
        $this->post(route('panel.daily_deposits.stood', $stood), ['rows' => [(string) $stood->id => ['reason' => 'repair']]])->assertSessionHasNoErrors();

        return [$user, $business->fresh(), $d];
    }

    public function test_the_list_of_a_day_with_filters_search_sums_and_paper(): void
    {
        [, $business, $d] = $this->six();
        $list = ArrearsList::of($business, self::DAY);
        $by = collect($list['rows'])->keyBy('name');
        $this->assertSame(['nothing', 'part', 'full', 'variable_nothing', 'stood', 'full'], $by->only(['রহিম', 'করিম', 'জব্বার', 'সালাম', 'বরকত', 'শফিক'])->sortKeysUsing(fn ($a, $b) => array_search($a, ['রহিম', 'করিম', 'জব্বার', 'সালাম', 'বরকত', 'শফিক'], true) <=> array_search($b, ['রহিম', 'করিম', 'জব্বার', 'সালাম', 'বরকত', 'শফিক'], true))->pluck('state')->all());
        $this->assertSame([70000, 25000, 0, 0, 0, -80000], array_map(fn ($n) => $by[$n]['next'], ['রহিম', 'করিম', 'জব্বার', 'সালাম', 'বরকত', 'শফিক']));
        $this->assertSame([280000, 265000, 95000, 80000, 1, 1, 1, 5], array_map(fn ($k) => $list['sums'][$k], ['due', 'in', 'next', 'ahead', 'nothing', 'part', 'variable_nothing', 'had']));

        $page = fn (array $q = []) => $this->get(route('panel.daily_arrears.index', $q))->assertOk();
        $page()->assertSee('কিছু দেননি: পুরো দিনের ৳৭০০.০০ বাকি')->assertSee('কিছু জমা হয়নি')->assertSee('১ দিনের বাকি: ২৩ ডিসেম্বর')->assertSee('১ জন কিছু দেননি, ১ জন কম দিয়েছেন')->assertSee('শফিক');
        $page(['show' => 'owes'])->assertSee('রহিম')->assertSee('করিম')->assertDontSee('শফিক')->assertDontSee('সালাম');
        $page(['show' => 'nothing'])->assertSee('রহিম')->assertSee('সালাম')->assertDontSee('করিম');
        $page(['q' => 'রহি'])->assertSee('রহিম')->assertDontSee('করিম');
        $page(['q' => '১১-১১১2'])->assertSee('করিম')->assertDontSee('রহিম');
        $page(['q' => 'নেই এমন'])->assertSee('এমন কেউ নেই।');
        $page(['print' => 1])->assertSee('window.print()', false)->assertSee('রহিম')->assertDontSee('জমার লক্ষ্য');
        $this->get(route('panel.daily_deposits.index'))->assertOk()->assertSee('আগের জের মিলিয়ে মোট বাকি ৳৯৫০.০০।')->assertSee(route('panel.daily_arrears.index'), false);

        // The next day: what went on stands as "before"; who had paid ahead owes nothing, though he brings nothing.
        $this->clockAt('2026-12-24 12:00');
        $this->get(route('panel.daily_arrears.index', ['day' => '২০২৬-১২-২৪']))->assertOk()->assertSee('২ দিনের বাকি: ২৩, ২৪ ডিসেম্বর')->assertSee('অগ্রিম থেকে মিটেছে');
        $next = collect(ArrearsList::of($business, '2026-12-24')['rows'])->keyBy('name');
        $this->assertSame([[70000, 140000], [25000, 95000], [-80000, -10000]], array_map(fn ($n) => [$next[$n]['before'], $next[$n]['next']], ['রহিম', 'করিম', 'শফিক']));

        // A deposit written late for the first day goes on by itself.
        $this->pay($this->row($business, self::DAY, $d['part']), '250');
        $this->assertSame(70000, collect(ArrearsList::of($business, '2026-12-24')['rows'])->firstWhere('name', 'করিম')['next']);
    }

    public function test_who_is_no_driver_is_not_in_the_list(): void
    {
        [, $business, $driver] = $this->ready();
        $party = Party::query()->withoutGlobalScope('business')->find($driver->party_id)->replicate(['id']);
        $party->forceFill(['id' => (string) Str::uuid(), 'name' => 'দোকানের ক্রেতা', 'mobile' => null])->save();
        Posting::post($business, self::DAY, ['1100' => ['debit' => 9900, 'party_id' => (string) $party->id], '3030' => ['credit' => 9900]], ['type' => 'test', 'id' => (string) Str::uuid()]);
        $this->assertSame(['রহিম'], array_column(ArrearsList::of($business, self::DAY)['rows'], 'name'));
    }

    public function test_one_notice_in_the_evening(): void
    {
        [$user, $business, $d] = $this->six();
        $all = fn () => Notification::query()->where('type', 'transport.evening')->where('channel', Notification::IN_APP)->get();
        EveningNews::run();
        $this->assertCount(0, $all());
        $this->clockAt(self::DAY.' 21:00');
        $this->assertSame(1, EveningNews::run());
        EveningNews::run();
        $this->clockAt(self::DAY.' 22:00');
        EveningNews::run();
        $note = $all()->sole();
        $this->assertSame((string) $user->id, (string) $note->user_id);
        $this->assertSame('আজ ১ জন কিছু দেননি, ১ জন কম দিয়েছেন, যা আনে তা-ই দেন এমন ১ জনের জমা লেখা হয়নি। সব চালকের মোট বাকি ৳৯৫০.০০।', $note->body);
        $this->assertStringContainsString('/panel/daily_arrears?day='.self::DAY, $note->url);
        $this->assertSame(0, DB::table('sms_messages')->count());

        // Switched off, and an hour of one's own.
        $this->clockAt('2026-12-24 21:00');
        $this->rules($business, ['notice' => 0]);
        $this->assertSame(0, EveningNews::run());
        $this->rules($business->fresh(), ['notice' => 1, 'notice_hour' => 22]);
        $this->assertSame(0, EveningNews::run());
        $this->clockAt('2026-12-24 22:00');
        $this->assertSame(1, EveningNews::run());
    }

    public function test_no_notice_on_a_day_without_duties(): void
    {
        $this->clockAt(self::DAY.' 21:00');
        [, $business] = $this->owner();
        $this->driver($business);
        $this->assertSame(0, EveningNews::run());
        // A vehicle that stood is no reason either.
        $this->target($business, $this->duty($business, $this->vehicle($business), $driver = $this->driver($business, 'করিম')), 700);
        DayBook::stood($business->fresh(), $this->row($business, self::DAY, $driver), 'holiday', null, null);
        $this->assertSame([0, DailyDay::STOOD], [EveningNews::run(), $this->row($business, self::DAY, $driver)->state]);
        $this->assertSame(0, Notification::query()->where('type', 'transport.evening')->count());
    }

    public function test_rights(): void
    {
        [, $business] = $this->ready();
        $this->signInStaff($business, 'viewer');
        $this->get(route('panel.daily_arrears.index'))->assertOk();
        $this->signInStaff($business, 'data_entry');
        $this->get(route('panel.daily_arrears.index'))->assertOk()->assertSee('রহিম');
        $this->get(route('panel.daily_backdated.index'))->assertForbidden();
        $this->owner();
        $this->get(route('panel.daily_arrears.index'))->assertOk()->assertDontSee('রহিম');
        $this->owner('farm');
        $this->get(route('panel.daily_arrears.index'))->assertRedirect();
    }
}
