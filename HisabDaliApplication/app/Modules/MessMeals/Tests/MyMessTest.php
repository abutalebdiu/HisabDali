<?php

namespace App\Modules\MessMeals\Tests;

use App\Modules\DataExports\Support\ExportSets;
use App\Modules\Mess\Support\MessSettings;
use App\Modules\Mess\Tests\MessSetup;
use App\Modules\MessMeals\Models\MessTurn;
use App\Modules\MessMeals\Support\Meals;
use App\Modules\MessMeals\Support\TurnNews;
use App\Modules\MessMeals\Support\Turns;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use Tests\TestCase;

/** M54.02 The own page of a member, and that a member learns nothing about the others by any address. Added by hand (batch 33). */
class MyMessTest extends TestCase
{
    use MessSetup;
    use RefreshDatabase;

    /** Pages of the panel that open for a login with the two own keys only; each was looked at before it came here. */
    private const OPEN_PAGES = ['panel.home', 'panel.my_mess.index', 'panel.mess_money.mine',
        'panel.api_menu', 'panel.api_forms.index', 'panel.help.index', 'panel.feedback.index', 'panel.feedback.create', 'panel.api_help.bundle', 'panel.api_help.feedback', 'panel.locations.api_search', 'panel.notifications.index', 'panel.notifications.preferences',
        'panel.api_notifications.index', 'panel.api_notifications.preferences', 'panel.tasks.index', 'panel.profit_loss.combined', 'panel.reports.index', 'panel.api_sync_pull', 'panel.api_sync_status'];

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpMess();
    }

    private function id(string $mate): string
    {
        return (string) $this->mate[$mate]->getKey();
    }

    public function test_he_writes_his_meals_and_guests_for_tomorrow(): void
    {
        $this->asRafiq();
        $this->get(route('panel.my_mess.index'))->assertOk()->assertSee(__('my_mess.day.tomorrow'))->assertSee(__('my_mess.day.until_any'))->assertSee(__('my_mess.turn.mine_none'));
        $this->post(route('panel.my_mess.save'), ['day' => '2026-12-25', 'meals' => ['own' => ['breakfast' => '½', 'lunch' => '০', 'dinner' => '১'], 'guest' => ['dinner' => '২']]])->assertSessionHasNoErrors()->assertRedirect(route('panel.my_mess.index'));
        $row = DB::table('mess_meals')->first();
        $this->assertSame([$this->id('rafiq'), '2026-12-25', 50, 0, 100, 200, true], [$row->member_id, $row->day, $row->breakfast, $row->lunch, $row->dinner, $row->guest_dinner, $row->by_self]);
        $this->get(route('panel.my_mess.index'))->assertOk()->assertSee(__('my_mess.day.mine'))->assertSee('value="½"', false);
        // The number of another member in the form changes nothing: the member is the one behind the login.
        $this->post(route('panel.my_mess.save'), ['member_id' => $this->id('karim'), 'day' => '2026-12-24', 'meals' => ['own' => ['lunch' => '০']]])->assertSessionHasNoErrors();
        $this->assertSame(0, DB::table('mess_meals')->where('member_id', $this->id('karim'))->count());
        $this->post(route('panel.my_mess.save'), ['day' => '2026-12-23', 'meals' => ['own' => ['lunch' => '০']]])->assertSessionHasErrors('form');
        $this->post(route('panel.my_mess.save'), ['day' => '2026-12-25', 'meals' => ['own' => ['lunch' => '১১']]])->assertSessionHasErrors('meals.own.lunch');
    }

    public function test_stopping_meals_ordinary_meals_and_the_hour(): void
    {
        MessSettings::save($this->mess, ['own_until' => 22]);
        $this->asRafiq();
        $this->get(route('panel.my_mess.index'))->assertOk()->assertSee('আজ রাত ১০টা পর্যন্ত')->assertSee(__('mess_meals.errors.own_late'));
        $this->post(route('panel.my_mess.off'), ['from' => '2026-12-25', 'until' => '2026-12-28'])->assertSessionHasNoErrors()->assertSessionHas('success', '৪ দিনের মিল বন্ধ করা হলো।');
        $this->get(route('panel.my_mess.index'))->assertOk()->assertSee('শুক্রবার, ২৫ ডিসেম্বর থেকে সোমবার, ২৮ ডিসেম্বর');
        $this->post(route('panel.my_mess.again'), ['from' => '2026-12-25', 'until' => '2026-12-28'])->assertSessionHasNoErrors();
        $this->assertSame(0, DB::table('mess_meals')->where('day', '>', '2026-12-24')->count());
        $this->post(route('panel.my_mess.off'), ['from' => '2026-12-25', 'until' => ''])->assertSessionHasErrors('until');
        $this->post(route('panel.my_mess.usual'), ['usual' => ['breakfast' => '১', 'lunch' => '০', 'dinner' => '১']])->assertSessionHasNoErrors();
        $this->assertSame(100, $this->mate['rafiq']->refresh()->usual['breakfast']);
        $this->assertSame(0, $this->mate['karim']->refresh()->usual['breakfast']);
    }

    public function test_meals_of_the_month_and_the_turn(): void
    {
        Turns::add($this->mess, $this->id('rafiq'), '2026-12-26', '2026-12-27', null);
        Turns::add($this->mess, $this->id('sohel'), '2026-12-24', '2026-12-24', null);
        Meals::checkMany($this->mess, ['2026-12-23' => [$this->id('rafiq') => ['guest' => ['lunch' => 100]]], '2026-12-24' => []], [], $this->messUserId);
        $this->asRafiq();
        $this->get(route('panel.my_mess.index'))->assertOk()->assertSee('আজ বাজার করবেন সোহেল।')->assertSee('শনিবার, ২৬ ডিসেম্বর থেকে রবিবার, ২৭ ডিসেম্বর')->assertSeeInOrder([__('my_mess.month.mine'), '৫', __('my_mess.month.all'), '১৭'])
            ->assertSee(__('mess_meals.errors.own_checked'))->assertDontSee('করিম')->assertDontSee('তুহিন');
        $this->get(route('panel.my_mess.index', ['month' => '2026-11']))->assertOk()->assertSee('নভেম্বর ২০২৬');
    }

    public function test_a_login_without_a_name_in_the_list_and_who_left(): void
    {
        // The owner who does not live there.
        $this->get(route('panel.my_mess.index'))->assertOk()->assertSee(__('my_mess.nobody.text'));
        $this->post(route('panel.my_mess.usual'), ['usual' => ['lunch' => '১']])->assertForbidden();
        $this->mate['rafiq']->forceFill(['membership_id' => null])->save();
        $this->asRafiq();
        $this->get(route('panel.my_mess.index'))->assertOk()->assertSee(__('my_mess.nobody.ask'))->assertDontSee('করিম');
        $this->post(route('panel.my_mess.save'), ['day' => '2026-12-25', 'meals' => ['own' => ['lunch' => '০']]])->assertForbidden();

        $login = DB::table('memberships')->where('user_id', $this->rafiqUser->getKey())->value('id');
        $this->mate['rafiq']->forceFill(['membership_id' => $login, 'left_on' => '2026-12-20'])->save();
        $this->asRafiq();
        $this->get(route('panel.my_mess.index'))->assertOk()->assertSee('রবিবার, ২০ ডিসেম্বর ২০২৬')->assertDontSee(__('my_mess.off.title'));
        $this->post(route('panel.my_mess.save'), ['day' => '2026-12-25', 'meals' => ['own' => ['lunch' => '০']]])->assertSessionHasErrors('form');
        // He sees how many meals the mess had only of a month in which he was there.
        $this->messClock('2027-01-05 10:00');
        $this->get(route('panel.my_mess.index'))->assertOk()->assertDontSee(__('my_mess.month.all'));
    }

    /** Every address of the panel, the account and the phone API, with and without an id in it. */
    public function test_no_address_tells_a_member_about_the_others(): void
    {
        // করিম shops today; সোহেল and তুহিন must not appear anywhere.
        Turns::add($this->mess, $this->id('karim'), '2026-12-24', '2026-12-24', null);
        $turn = Turns::add($this->mess, $this->id('sohel'), '2026-12-26', '2026-12-28', null);
        Meals::checkMany($this->mess, ['2026-12-22' => [$this->id('sohel') => ['own' => ['lunch' => 850], 'guest' => ['dinner' => 750]]], '2026-12-23' => []], [], $this->messUserId);
        DB::table('mess_turns')->where('id', '!=', $turn->getKey())->update(['told_at' => null]);
        TurnNews::run();
        $secrets = ['সোহেল', 'তুহিন', '1711000902', '1711000903', '1711000904', '৮½', '৭½', $this->id('sohel'), (string) $this->mate['sohel']->party_id];
        $ids = ['party' => (string) $this->mate['sohel']->party_id, 'messTurn' => (string) $turn->getKey(), 'messMember' => $this->id('sohel'), 'member' => $this->id('sohel')];
        $this->asRafiq();
        $leaks = $opened = [];

        foreach (Route::getRoutes() as $route) {
            if (! in_array('GET', $route->methods(), true) || ! Str::startsWith($route->uri(), ['panel', 'api', 'account']) || count($route->parameterNames()) > 1) {
                continue;
            }

            $name = $route->parameterNames()[0] ?? null;
            $address = url($name === null ? $route->uri() : preg_replace('/\{[^}]+\}/', $ids[$name] ?? $ids['messMember'], $route->uri()));

            foreach ($name === null ? [$address, $address.'?q='.urlencode('সোহেল').'&month=2026-12&day=2026-12-22&member='.$this->id('sohel').'&member_id='.$this->id('sohel')] : [$address] as $i => $url) {
                $this->freshAccess();
                $response = $this->get($url);
                $this->assertNotSame(500, $response->status(), $url);

                if ($response->status() !== 200) {
                    continue;
                }

                $opened[(string) $route->getName()] = true;
                $body = $response->baseResponse instanceof \Symfony\Component\HttpFoundation\StreamedResponse || $response->baseResponse instanceof \Symfony\Component\HttpFoundation\BinaryFileResponse ? $response->streamedContent() : (string) $response->getContent();

                // What he typed into a search himself stands in the address and its box.
                foreach ($i === 0 ? $secrets : array_diff($secrets, ['সোহেল', $this->id('sohel')]) as $secret) {
                    str_contains($body, $secret) && $leaks[] = "{$route->getName()} ({$url}): {$secret}";
                }
            }
        }

        $this->assertSame([], $leaks, implode("\n", $leaks));
        $this->assertArrayHasKey('panel.my_mess.index', $opened);
        $panel = array_values(array_filter(array_keys($opened), fn (string $n) => str_starts_with($n, 'panel.')));
        $this->assertNotContains('panel.mess_meals.index', $panel);
        $this->assertNotContains('panel.mess_turns.print', $panel);
        // New pages that open for a member are looked at first and then added above.
        $this->assertSame([], array_values(array_diff($panel, self::OPEN_PAGES)));
        $this->get(route('panel.my_mess.index'))->assertSee('করিম');

        foreach (['save' => 'panel.mess_meals.save', 'week' => 'panel.mess_meals.week.save', 'open' => 'panel.mess_meals.open.save', 'plan' => 'panel.mess_turns.plan.save', 'store' => 'panel.mess_turns.store'] as $post) {
            $this->post(route($post), [])->assertForbidden();
        }
        $this->post(route('panel.mess_turns.swap', $turn), ['other' => MessTurn::query()->withoutGlobalScope('business')->where('id', '!=', $turn->getKey())->value('id')])->assertForbidden();
        $this->delete(route('panel.mess_turns.destroy', $turn))->assertForbidden();
    }

    public function test_what_he_takes_along_is_his_own(): void
    {
        Meals::check($this->mess, '2026-12-24', [], [], $this->messUserId);
        Turns::add($this->mess, $this->id('karim'), '2026-12-24', '2026-12-24', null);
        $sets = collect(ExportSets::personal($this->rafiqUser))->keyBy('key');
        $this->assertSame([1, 0], [$sets['mess_meals']['query']->count(), $sets['mess_turns']['query']->count()]);
        $this->assertNotContains('member_id', $sets['mess_meals']['columns']);
        \App\Modules\MessMoney\Support\MessCash::give($this->mess, [$this->id('rafiq') => 1111_00, $this->id('karim') => 2222_00], ['day' => '2026-12-02', 'account' => $this->messAccount('1010'), 'words' => 'গোপন কথা', 'key' => (string) Str::uuid()], $this->messUserId);
        $mine = $sets['mess_money']['query']->get();
        $this->assertSame([1, 1111_00], [$mine->count(), (int) $mine->first()->total_paisa]);
        $this->assertStringNotContainsString('গোপন', (string) $mine);
    }
}
