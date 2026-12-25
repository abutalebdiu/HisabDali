<?php

namespace App\Modules\MessMeals\Tests;

use App\Modules\Mess\Support\Mess;
use App\Modules\Mess\Support\MessException;
use App\Modules\Mess\Support\MessSettings;
use App\Modules\Mess\Tests\MessSetup;
use App\Modules\MessMeals\Support\Counts;
use App\Modules\MessMeals\Support\Meals;
use App\Modules\MessMeals\Support\MealWords;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** M54.02 Writing meals: the sheet, own meals, days checked, counts of a month. Added by hand (batch 33). */
class MealsTest extends TestCase
{
    use MessSetup;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpMess();
    }

    /** @return array<string, array<string, array<string, int>>> */
    private function meal(string $mate, array $own, array $guest = []): array
    {
        return [(string) $this->mate[$mate]->getKey() => ['own' => $own, 'guest' => $guest]];
    }

    private function id(string $mate): string
    {
        return (string) $this->mate[$mate]->getKey();
    }

    private function assertRefused(string $words, \Closure $do): void
    {
        try {
            $do();
        } catch (MessException $e) {
            $this->assertStringContainsString($words, $e->getMessage());

            return;
        }

        $this->fail('Not refused: '.$words);
    }

    public function test_a_day_takes_ordinary_meals_and_what_is_written_and_counts_only_when_checked(): void
    {
        Meals::own($this->mess, $this->mate['rafiq'], '2026-12-25', ['lunch' => 0], ['dinner' => 100], (string) $this->rafiqUser->getKey());
        $before = Meals::totals($this->mess, '2026-12');
        $this->assertSame([[], 0, 24], [$before['members'], $before['units'], count($before['open_days'])]);

        $this->messClock('2026-12-25 21:00');
        // করিম ate a morning meal (counts half), সোহেল nothing, তুহিন is not on the sheet that was sent.
        Meals::check($this->mess, '2026-12-25', $this->meal('karim', ['breakfast' => 100, 'lunch' => 100, 'dinner' => 100]) + $this->meal('sohel', ['lunch' => 0, 'dinner' => 0]), [], $this->messUserId);
        $made = Meals::totals($this->mess, '2026-12');

        $this->assertSame(['own' => 100, 'guest' => 100, 'units' => 200], $made['members'][$this->id('rafiq')]);
        $this->assertSame(['own' => 250, 'guest' => 0, 'units' => 250], $made['members'][$this->id('karim')]);
        $this->assertSame(200, $made['members'][$this->id('tuhin')]['units']);
        $this->assertArrayNotHasKey($this->id('sohel'), $made['members']);
        $this->assertSame(650, $made['units']);
        $this->assertCount(24, $made['open_days']);
        $this->assertNotContains('2026-12-25', $made['open_days']);
        // His own writing keeps his mark; what the sheet filled in has none.
        $this->assertSame([true, false], [(bool) DB::table('mess_meals')->where('member_id', $this->id('rafiq'))->value('by_self'), (bool) DB::table('mess_meals')->where('member_id', $this->id('karim'))->value('by_self')]);
    }

    public function test_what_a_member_wrote_while_the_sheet_was_open_holds_where_the_manager_touched_nothing(): void
    {
        $day = '2026-12-24';
        $was = $this->meal('rafiq', ['breakfast' => 0, 'lunch' => 100, 'dinner' => 100], ['breakfast' => 0, 'lunch' => 0, 'dinner' => 0]);
        Meals::own($this->mess, $this->mate['rafiq'], $day, ['lunch' => 100, 'dinner' => 0], [], (string) $this->rafiqUser->getKey());
        Meals::check($this->mess, $day, $was, $was, $this->messUserId);
        $this->assertSame(100, Meals::totals($this->mess, '2026-12')['members'][$this->id('rafiq')]['units']);

        // The manager changes it by hand: his word holds, and the log tells it without a name.
        Meals::check($this->mess, $day, $this->meal('rafiq', ['lunch' => 50]), $was, $this->messUserId);
        $this->assertSame(50, Meals::totals($this->mess, '2026-12')['members'][$this->id('rafiq')]['units']);
        $log = DB::table('audit_logs')->where('event', 'home.mess.meal.changed')->get();
        $this->assertCount(1, $log);
        $this->assertStringNotContainsString('রফিক', json_encode($log, JSON_UNESCAPED_UNICODE));
        // Nothing changed: no second line.
        Meals::check($this->mess, $day, [], [], $this->messUserId);
        $this->assertSame(1, DB::table('audit_logs')->where('event', 'home.mess.meal.changed')->count());
        $this->assertSame(1, DB::table('mess_days')->count());
    }

    public function test_who_comes_leaves_or_does_not_eat(): void
    {
        $late = $this->messMember('হাসান', '2026-12-23');
        $gone = $this->messMember('জামাল', '2026-11-01', null, null, '2026-12-21');
        $away = $this->messMember('নাসির', '2026-11-01');
        $away->forceFill(['eats' => false])->save();
        Meals::checkMany($this->mess, ['2026-12-21' => [], '2026-12-22' => [], '2026-12-23' => []], [], $this->messUserId);
        $made = Meals::totals($this->mess, '2026-12')['members'];
        $this->assertSame([200, 200, 600], [$made[(string) $late->getKey()]['units'], $made[(string) $gone->getKey()]['units'], $made[$this->id('karim')]['units']]);
        $this->assertArrayNotHasKey((string) $away->getKey(), $made);
        // One day he eats with them all the same.
        Meals::check($this->mess, '2026-12-23', [(string) $away->getKey() => ['own' => ['dinner' => 100]]], [], $this->messUserId);
        $this->assertSame(100, Meals::totals($this->mess, '2026-12')['members'][(string) $away->getKey()]['units']);
        $this->assertRefused('সদস্য বেছে নিন', fn () => Meals::check($this->mess, '2026-12-22', [(string) $gone->getKey() => ['own' => ['dinner' => 100]]], [], $this->messUserId));
        $this->assertSame('2026-12-21', Meals::lastDay($gone));
    }

    public function test_days_and_numbers_that_are_refused(): void
    {
        $this->assertRefused('আজকের পরের', fn () => Meals::check($this->mess, '2026-12-25', [], [], $this->messUserId));
        $this->assertRefused('৬২ দিনের', fn () => Meals::check($this->mess, '2026-10-22', [], [], $this->messUserId));
        $this->assertRefused('আধা করে', fn () => Meals::check($this->mess, '2026-12-24', $this->meal('karim', ['lunch' => 30]), [], $this->messUserId));
        $this->assertRefused('আধা করে', fn () => Meals::check($this->mess, '2026-12-24', $this->meal('karim', ['lunch' => 1050]), [], $this->messUserId));
        $this->assertRefused('আধা করে', fn () => Meals::check($this->mess, '2026-12-24', $this->meal('karim', ['lunch' => -50]), [], $this->messUserId));
        // All or none: a wrong day takes the right one with it.
        $this->assertRefused('আজকের পরের', fn () => Meals::checkMany($this->mess, ['2026-12-24' => [], '2026-12-25' => []], [], $this->messUserId));
        $this->assertSame(0, DB::table('mess_days')->count() + DB::table('mess_meals')->count());
    }

    public function test_until_when_a_member_writes_himself(): void
    {
        [$rafiq, $by] = [$this->mate['rafiq'], (string) $this->rafiqUser->getKey()];
        $this->assertSame([null, null, 'own_past', 'own_far'], [Meals::whyNot($this->mess, $rafiq, '2026-12-24'), Meals::whyNot($this->mess, $rafiq, '2026-12-25'), Meals::whyNot($this->mess, $rafiq, '2026-12-23'), Meals::whyNot($this->mess, $rafiq, '2027-03-01')]);
        MessSettings::save($this->mess, ['own_until' => 22]);
        $this->assertSame(['own_late', null], [Meals::whyNot($this->mess, $rafiq, '2026-12-24'), Meals::whyNot($this->mess, $rafiq, '2026-12-25')]);
        $this->messClock('2026-12-24 21:59');
        $this->assertNull(Meals::whyNot($this->mess, $rafiq, '2026-12-25'));
        $this->messClock('2026-12-24 22:00');
        $this->assertRefused('সময় শেষ', fn () => Meals::own($this->mess, $rafiq, '2026-12-25', ['lunch' => 0], [], $by));
        MessSettings::save($this->mess, ['own_until' => null]);
        Meals::check($this->mess, '2026-12-24', [], [], $this->messUserId);
        $this->assertRefused('দেখে ফেলেছেন', fn () => Meals::own($this->mess, $rafiq, '2026-12-24', ['lunch' => 0], [], $by));
        MessSettings::save($this->mess, ['own_meals' => false]);
        $this->assertRefused('ম্যানেজার লেখেন', fn () => Meals::own($this->mess, $rafiq, '2026-12-25', ['lunch' => 0], [], $by));
    }

    public function test_meals_stopped_for_a_time_and_on_again(): void
    {
        [$rafiq, $by] = [$this->mate['rafiq'], (string) $this->rafiqUser->getKey()];
        $this->assertSame(5, Meals::off($this->mess, $rafiq, '2026-12-20', '2026-12-28', $by));
        $this->assertSame(['2026-12-24', '2026-12-28'], [DB::table('mess_meals')->min('day'), DB::table('mess_meals')->max('day')]);
        $this->assertSame(2, Meals::usualAgain($this->mess, $rafiq, '2026-12-27', '2026-12-28'));
        $this->assertSame(3, DB::table('mess_meals')->count());
        $this->assertRefused('আগে হতে পারে না', fn () => Meals::off($this->mess, $rafiq, '2026-12-28', '2026-12-27', $by));
        $this->assertRefused('৬২ দিন', fn () => Meals::off($this->mess, $rafiq, '2026-12-28', '2027-06-27', $by));
        Meals::check($this->mess, '2026-12-24', [], [], $this->messUserId);
        $this->assertSame(0, Meals::usualAgain($this->mess, $rafiq, '2026-12-24', '2026-12-24'));
        $this->assertArrayNotHasKey($this->id('rafiq'), Meals::totals($this->mess, '2026-12')['members']);
    }

    public function test_new_ordinary_meals_leave_days_gone_by_as_they_were(): void
    {
        MessSettings::save($this->mess, ['own_until' => 22]);
        Meals::ownUsual($this->mess, $this->mate['rafiq'], ['breakfast' => 100, 'lunch' => 0, 'dinner' => 50], (string) $this->rafiqUser->getKey());
        $this->assertSame(['breakfast' => 100, 'dinner' => 50, 'lunch' => 0], collect($this->mate['rafiq']->refresh()->usual)->sortKeys()->all());
        Meals::checkMany($this->mess, ['2026-12-23' => [], '2026-12-24' => []], [], $this->messUserId);
        // Yesterday and today (too late to write it himself) with two meals each.
        $this->assertSame(400, Meals::totals($this->mess, '2026-12')['members'][$this->id('rafiq')]['units']);
        $this->messClock('2026-12-25 20:00');
        Meals::check($this->mess, '2026-12-25', [], [], $this->messUserId);
        $this->assertSame(500, Meals::totals($this->mess, '2026-12')['members'][$this->id('rafiq')]['units']);
    }

    public function test_a_new_count_holds_from_the_next_month_and_never_moves_one_gone_by(): void
    {
        Meals::check($this->mess, '2026-12-24', $this->meal('karim', ['breakfast' => 100, 'lunch' => 100, 'dinner' => 100]), [], $this->messUserId);
        $this->assertSame('2027-01', Counts::set($this->mess, ['breakfast' => 100, 'lunch' => 100, 'dinner' => 0], $this->messUserId));
        $this->assertSame([50, 100, 100], array_values(Counts::of($this->mess, '2026-12')));
        $this->assertSame([50, 100, 100], array_values(Counts::of($this->mess, '2026-11')));
        $this->assertSame(['breakfast', 'lunch'], Counts::kinds($this->mess, '2027-02'));
        $this->assertSame(250, Meals::totals($this->mess, '2026-12')['members'][$this->id('karim')]['units']);
        // In January the night meal does not exist any more: the ordinary meals leave it out.
        $this->messClock('2027-01-01 20:00');
        Meals::check($this->mess, '2027-01-01', [], [], $this->messUserId);
        $this->assertSame(100, Meals::totals($this->mess, '2027-01')['members'][$this->id('karim')]['units']);
        // February: nothing is checked yet, so a change counts at once.
        $this->messClock('2027-02-01 08:00');
        $this->assertSame('2027-02', Counts::set($this->mess, ['breakfast' => 50, 'lunch' => 100, 'dinner' => 100], $this->messUserId));
        $this->assertSame(100, Meals::totals($this->mess, '2027-01')['members'][$this->id('karim')]['units']);
        $this->assertRefused('অন্তত এক বেলার', fn () => Counts::set($this->mess, [], $this->messUserId));
    }

    public function test_open_days_begin_with_the_first_member(): void
    {
        DB::table('mess_members')->update(['joined_on' => '2026-12-22']);
        $this->assertSame(['2026-12-22', '2026-12-23', '2026-12-24'], Meals::totals($this->mess, '2026-12')['open_days']);
        $this->assertSame([], Meals::totals($this->mess, '2027-01')['open_days']);
        $this->assertSame([], Meals::totals($this->mess, '2026-11')['open_days']);
    }

    public function test_numbers_of_meals_in_words(): void
    {
        $this->assertSame(['০', '½', '১', '১½', '১২.২৫'], array_map(MealWords::show(...), [0, 50, 100, 150, 1225]));
        $this->assertSame(['রাত ১০টা', 'সকাল ৬টা', 'সন্ধ্যা ৭টা'], array_map(MealWords::hour(...), [22, 6, 19]));
        $this->assertSame('বৃহস্পতিবার, ২৪ ডিসেম্বর', MealWords::day(Mess::today()));
    }

    public function test_who_left_takes_later_meals_and_turns_along(): void
    {
        $rafiq = $this->mate['rafiq'];
        Meals::off($this->mess, $rafiq, '2026-12-26', '2026-12-28', null);
        \App\Modules\MessMeals\Support\Turns::add($this->mess, $this->id('rafiq'), '2026-12-27', '2026-12-28', null);
        $rafiq->forceFill(['left_on' => '2026-12-24'])->save();
        Meals::left($this->mess, $rafiq);
        $this->assertSame(0, DB::table('mess_meals')->count() + DB::table('mess_turns')->count());
    }

    public function test_the_manager_changes_who_eats_and_who_leaves(): void
    {
        $karim = $this->mate['karim'];
        \App\Modules\MessPeople\Support\Members::change($this->mess, $karim, $this->messOwner, ['eats' => false]);
        Meals::checkMany($this->mess, ['2026-12-23' => [], '2026-12-24' => []], [], $this->messUserId);
        // Yesterday he still ate; from today on he does not.
        $this->assertSame(200, Meals::totals($this->mess, '2026-12')['members'][$this->id('karim')]['units']);

        // What he wants to eat tomorrow does not keep him from leaving today.
        Meals::own($this->mess, $this->mate['rafiq'], '2026-12-25', ['lunch' => 100], [], null);
        \App\Modules\MessMeals\Support\Turns::add($this->mess, $this->id('rafiq'), '2026-12-27', '2026-12-28', null);
        \App\Modules\MessPeople\Support\Members::leave($this->mess, $this->mate['rafiq'], '2026-12-24');
        $this->assertSame([0, 0], [DB::table('mess_meals')->where('day', '2026-12-25')->count(), DB::table('mess_turns')->count()]);
    }
}
