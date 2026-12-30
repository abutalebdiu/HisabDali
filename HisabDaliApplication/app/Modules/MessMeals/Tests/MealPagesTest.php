<?php

namespace App\Modules\MessMeals\Tests;

use App\Modules\DataExports\Support\ExportSets;
use App\Modules\Mess\Support\MessRoles;
use App\Modules\Mess\Support\MessSettings;
use App\Modules\Mess\Tests\MessSetup;
use App\Modules\MessMeals\Database\Seeders\MessMealsDemo;
use App\Modules\MessMeals\Support\Counts;
use App\Modules\MessMeals\Support\Meals;
use App\Modules\MessMeals\Support\MealWords;
use App\Modules\MessMeals\Support\Turns;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** M54.02 The pages of meals for the manager: a day, seven days, a month, days not checked, rules, papers. Added by hand (batch 33). */
class MealPagesTest extends TestCase
{
    use MessSetup;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpMess();
    }

    private function id(string $mate): string
    {
        return (string) $this->mate[$mate]->getKey();
    }

    /** @return array<string, mixed> */
    private function sheet(array $meals, array $more = []): array
    {
        return $more + ['day' => '2026-12-24', 'meals' => $meals, 'was' => '{}', 'end' => '1'];
    }

    private function units(string $mate, string $month = '2026-12'): int
    {
        return Meals::totals($this->mess, $month)['members'][$this->id($mate)]['units'] ?? 0;
    }

    public function test_the_sheet_of_a_day_with_bangla_digits_and_halves(): void
    {
        $page = $this->get(route('panel.mess_meals.index'))->assertOk()->assertSee('রফিক')->assertSee(__('mess_meals.sheet.ok'))->assertSee(__('mess_meals.sheet.not_checked'))->assertDontSee('01711000');
        $page->assertSee('name="meals['.$this->id('karim').'][own][lunch]" value="১"', false);
        $this->post(route('panel.mess_meals.save'), $this->sheet([$this->id('karim') => ['own' => ['breakfast' => '½', 'lunch' => '১½', 'dinner' => '২'], 'guest' => ['lunch' => '০.৫']], $this->id('rafiq') => ['own' => ['breakfast' => '', 'lunch' => '1', 'dinner' => '']]]))
            ->assertSessionHasNoErrors()->assertRedirect(route('panel.mess_meals.index', ['day' => '2026-12-24']));
        $this->assertSame([425, 100, 200], [$this->units('karim'), $this->units('rafiq'), $this->units('sohel')]);
        $this->get(route('panel.mess_meals.index'))->assertOk()->assertSee(__('mess_meals.sheet.save_again'))->assertSee('value="১½"', false);

        foreach ([['lunch' => '১১'], ['lunch' => '-1'], ['lunch' => '০.৩'], ['lunch' => 'দুই']] as $wrong) {
            $this->post(route('panel.mess_meals.save'), $this->sheet([$this->id('karim') => ['own' => $wrong]]))->assertSessionHasErrors('meals.'.$this->id('karim').'.own.lunch');
        }

        // The page with a wrong box shows it again, with the words beside it.
        $this->from(route('panel.mess_meals.index'))->followingRedirects()->post(route('panel.mess_meals.save'), $this->sheet([$this->id('karim') => ['own' => ['lunch' => '১১']]]))->assertOk()->assertSee('value="১১"', false)->assertSee('class="error"', false);
        $this->post(route('panel.mess_meals.save'), array_diff_key($this->sheet([]), ['end' => 1]))->assertSessionHasErrors('end');
        $this->post(route('panel.mess_meals.save'), $this->sheet([], ['day' => '2026-12-25']))->assertSessionHasErrors('day');
        $this->post(route('panel.mess_meals.save'), $this->sheet(['11111111-1111-4111-8111-111111111111' => ['own' => ['lunch' => '1']]]))->assertSessionHasErrors('form');
        $this->assertSame(425, $this->units('karim'));
    }

    public function test_seven_days_in_one_sheet(): void
    {
        $this->get(route('panel.mess_meals.week'))->assertOk()->assertSee('name="meals[2026-12-24]['.$this->id('tuhin').'][dinner]"', false);
        $was = json_encode(['2026-12-22' => [$this->id('karim') => ['own' => ['breakfast' => 0, 'lunch' => 100, 'dinner' => 100]]], '2026-12-23' => [$this->id('karim') => ['own' => ['breakfast' => 0, 'lunch' => 100, 'dinner' => 100]]]]);
        $same = ['breakfast' => '০', 'lunch' => '১', 'dinner' => '১'];
        // The 24th is ticked, the 23rd is changed without a tick, the 22nd has neither.
        $this->post(route('panel.mess_meals.week.save'), ['until' => '2026-12-24', 'days' => ['2026-12-24'], 'was' => $was, 'end' => '1', 'meals' => ['2026-12-24' => [$this->id('karim') => ['lunch' => '০'] + $same], '2026-12-23' => [$this->id('karim') => ['dinner' => '½'] + $same], '2026-12-22' => [$this->id('karim') => $same]]])
            ->assertSessionHasNoErrors()->assertRedirect(route('panel.mess_meals.week', ['until' => '2026-12-24']));
        $this->assertSame(['2026-12-23', '2026-12-24'], Meals::checkedDays($this->mess, '2026-12-01', '2026-12-31'));
        $this->assertSame([250, 400], [$this->units('karim'), $this->units('sohel')]);
        $this->post(route('panel.mess_meals.week.save'), ['was' => '{}', 'end' => '1'])->assertSessionHas('error');
        $this->post(route('panel.mess_meals.week.save'), ['days' => ['2026-12-25'], 'was' => '{}', 'end' => '1'])->assertSessionHasErrors('days.0');
    }

    public function test_days_nobody_has_checked_in_one_press(): void
    {
        $this->get(route('panel.mess_meals.index'))->assertSee(route('panel.mess_meals.open'));
        $this->get(route('panel.mess_meals.open'))->assertOk()->assertSee('value="2026-12-23"', false)->assertSee('৮ মিল');
        $this->post(route('panel.mess_meals.open.save'), [])->assertSessionHasErrors('days');
        Meals::check($this->mess, '2026-12-22', [$this->id('karim') => ['own' => ['lunch' => 0, 'dinner' => 0]]], [], $this->messUserId);
        $this->post(route('panel.mess_meals.open.save'), ['days' => ['2026-12-22', '2026-12-23']])->assertSessionHasNoErrors()->assertRedirect();
        // The day somebody else checked meanwhile stays as it is.
        $this->assertSame([200, 400], [$this->units('karim'), $this->units('sohel')]);
        $this->get(route('panel.mess_meals.open'))->assertDontSee('value="2026-12-23"', false);
    }

    public function test_the_month_on_the_page_on_paper_and_as_a_file(): void
    {
        Meals::check($this->mess, '2026-12-23', [$this->id('karim') => ['guest' => ['dinner' => 100]]], [], $this->messUserId);

        foreach (['panel.mess_meals.month', 'panel.mess_meals.print'] as $page) {
            $this->get(route($page, ['month' => '2026-12']))->assertOk()->assertSee('করিম')->assertSee('ডিসেম্বর ২০২৬')->assertSee('৯')->assertDontSee('01711000');
        }
        $file = $this->get(route('panel.mess_meals.export', ['month' => '2026-12']))->assertOk();
        $this->assertStringContainsString('mess_meals_2026-12.xlsx', (string) $file->headers->get('content-disposition'));
        $this->assertSame(2, DB::table('audit_logs')->where('event', 'home.mess.meal.exported')->count());
        $this->get(route('panel.mess_meals.month', ['month' => '2027-05']))->assertOk()->assertSee('ডিসেম্বর ২০২৬');
        $this->get(route('panel.reports.index'))->assertOk()->assertSee('মাসের মিল');
        // Batch 46: the button of the first page had no word of its own.
        $this->get(route('panel.home'))->assertOk()->assertSee(route('panel.mess_meals.index'))->assertSee('আজকের মিল')->assertDontSee('panel.menu.mess_meals');
    }

    public function test_rules_for_meals(): void
    {
        Meals::check($this->mess, '2026-12-24', [], [], $this->messUserId);
        $this->get(route('panel.mess_meals.settings'))->assertOk()->assertSee('জানুয়ারি ২০২৭');
        $this->put(route('panel.mess_meals.settings.save'), ['counts' => ['breakfast' => '0', 'lunch' => '100', 'dinner' => '100'], 'own_meals' => '1', 'own_until' => '21'])->assertSessionHasNoErrors();
        $this->assertSame([50, 0], [Counts::of($this->mess, '2026-12')['breakfast'], Counts::of($this->mess, '2027-01')['breakfast']]);
        $set = MessSettings::of($this->mess->refresh());
        $this->assertSame([true, 21], [$set['own_meals'], $set['own_until']]);
        $this->put(route('panel.mess_meals.settings.save'), ['counts' => ['breakfast' => '0', 'lunch' => '0', 'dinner' => '0']])->assertSessionHasErrors('counts');
        // Refused as a whole: the other rules stay too.
        $this->assertSame(21, MessSettings::of($this->mess->refresh())['own_until']);
        $this->put(route('panel.mess_meals.settings.save'), ['counts' => ['breakfast' => '30', 'lunch' => '0', 'dinner' => '100']])->assertSessionHasErrors('counts.breakfast');
    }

    public function test_a_closed_month_cannot_be_changed(): void
    {
        if (! class_exists(\App\Modules\MessMoney\Support\Months::class)) {
            $this->markTestSkipped('MessMoney is not there yet.');
        }

        $this->messClock('2026-12-02 10:00');
        DB::table('mess_months')->insert(['id' => (string) \Illuminate\Support\Str::uuid7(), 'business_id' => $this->mess->getKey(), 'month' => '2026-11', 'state' => 'closed', 'created_at' => now(), 'updated_at' => now()] + self::filler('mess_months'));
        $this->assertTrue(Meals::closed($this->mess, '2026-11'));
        $this->get(route('panel.mess_meals.index', ['day' => '2026-11-30']))->assertOk()->assertSee(__('mess_meals.sheet.closed'))->assertDontSee(__('mess_meals.sheet.ok'));
        $this->post(route('panel.mess_meals.save'), $this->sheet([], ['day' => '2026-11-30']))->assertSessionHasErrors('day');
        $this->assertSame(0, DB::table('mess_days')->count());
        $this->get(route('panel.mess_meals.week'))->assertOk()->assertDontSee('name="meals[2026-11-30]', false)->assertSee('name="meals[2026-12-01]', false);
    }

    /** Whatever else a row of the money part must have. @return array<string, mixed> */
    private static function filler(string $table): array
    {
        $out = [];

        foreach (\Illuminate\Support\Facades\Schema::getColumns($table) as $c) {
            if (! $c['nullable'] && $c['default'] === null && ! in_array($c['name'], ['id', 'business_id', 'month', 'state'], true)) {
                $out[$c['name']] = str_contains($c['type_name'], 'json') ? '{}' : (str_contains($c['type_name'], 'time') ? now() : (str_contains($c['type_name'], 'int') ? 1 : 'x'));
            }
        }

        return $out;
    }

    public function test_every_page_in_english_has_all_its_words(): void
    {
        $turn = Turns::add($this->mess, $this->id('rafiq'), '2026-12-24', '2026-12-25', null);
        Meals::check($this->mess, '2026-12-23', [$this->id('karim') => ['guest' => ['dinner' => 100]]], [], $this->messUserId);
        $pages = [route('panel.mess_meals.index'), route('panel.mess_meals.index', ['day' => '2026-12-23']), route('panel.mess_meals.index', ['day' => '2026-09-01']), route('panel.mess_meals.month'), route('panel.mess_meals.week'), route('panel.mess_meals.open'), route('panel.mess_meals.settings'), route('panel.mess_meals.print'),
            route('panel.mess_turns.index'), route('panel.mess_turns.create'), route('panel.mess_turns.edit', $turn), route('panel.mess_turns.plan'), route('panel.mess_turns.print'), route('panel.my_mess.index')];

        foreach (['bn', 'en'] as $locale) {
            $this->withSession(['locale' => $locale]);

            foreach ($pages as $page) {
                $text = strip_tags(preg_replace(['#<script.*?</script>#s', '#<style.*?</style>#s'], '', (string) $this->get($page)->assertOk()->getContent()));
                $this->assertDoesNotMatchRegularExpression('/\b(mess|mess_meals|mess_turns|my_mess|ui)\.[a-z_]+/', $text, $page);
                $this->assertDoesNotMatchRegularExpression('/(^|\s):[a-z]+\b/', $text, $page);
            }
        }

        $this->withSession(['locale' => 'en'])->get(route('panel.mess_meals.index'))->assertSee('All is right')->assertSee('Thursday, 24 December');
    }

    public function test_who_only_looks_and_who_runs_the_mess(): void
    {
        $manager = MessRoles::role($this->mess, MessRoles::MANAGER);
        DB::table('memberships')->where('user_id', $this->rafiqUser->getKey())->update(['role_id' => $manager->getKey()]);
        $this->asRafiq();
        $this->get(route('panel.mess_meals.index'))->assertOk()->assertSee(__('mess_meals.sheet.ok'));
        $this->get(route('panel.mess_meals.settings'))->assertOk();
        $this->post(route('panel.mess_meals.save'), $this->sheet([]))->assertSessionHasNoErrors();
        $this->get(route('panel.my_mess.index'))->assertOk();

        $manager->syncPermissions(['home.mess.meal.view']);
        $this->asRafiq();
        $this->get(route('panel.mess_meals.index'))->assertOk()->assertDontSee(__('mess_meals.sheet.save_again'))->assertSee('করিম');
        $this->get(route('panel.mess_turns.index'))->assertOk()->assertDontSee(route('panel.mess_turns.plan'));

        foreach (['panel.mess_meals.week', 'panel.mess_meals.open', 'panel.mess_meals.settings', 'panel.mess_turns.plan', 'panel.mess_turns.create', 'panel.my_mess.index'] as $page) {
            $this->get(route($page))->assertForbidden();
        }
        $this->post(route('panel.mess_meals.save'), $this->sheet([]))->assertForbidden();
        $this->post(route('panel.mess_turns.plan.save'), [])->assertForbidden();
    }

    public function test_the_own_data_of_the_mess_can_be_taken_along(): void
    {
        Meals::check($this->mess, '2026-12-24', [], [], $this->messUserId);
        $keys = array_column(ExportSets::business($this->mess)['sets'], 'key');
        $this->assertSame([], array_diff(['mess_days', 'mess_meals', 'mess_day_counts', 'mess_turns'], $keys));
    }

    public function test_the_demo(): void
    {
        MessMealsDemo::fill($this->mess, $this->messOwner, array_values($this->mate));
        $this->assertSame(['2026-12-24'], Meals::totals($this->mess, '2026-12')['open_days']);
        $this->assertGreaterThan(20000, Meals::totals($this->mess, '2026-11')['units']);
        $this->assertNotNull(Turns::shopperOn($this->mess, '2026-12-24'));
        $this->get(route('panel.mess_meals.month', ['month' => '2026-11']))->assertOk()->assertSee(MealWords::show(Meals::totals($this->mess, '2026-11')['units']));
    }
}
