<?php

namespace App\Modules\MessMeals\Tests;

use App\Modules\Mess\Support\MessException;
use App\Modules\Mess\Tests\MessSetup;
use App\Modules\MessMeals\Models\MessTurn;
use App\Modules\MessMeals\Support\Meals;
use App\Modules\MessMeals\Support\TurnNews;
use App\Modules\MessMeals\Support\Turns;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** M54.03 Bazar turns: planning, changing, the pages and the notice of the evening before. Added by hand (batch 33). */
class TurnsTest extends TestCase
{
    use MessSetup;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpMess();
    }

    /** @return list<string> "24-25 রফিক" */
    private function plan(): array
    {
        return MessTurn::query()->with('member.party')->orderBy('from_on')->get()->map(fn (MessTurn $t) => $t->from_on->format('d').'-'.$t->until_on->format('d').' '.$t->member->name())->all();
    }

    private function ids(string ...$who): array
    {
        return array_map(fn (string $k) => (string) $this->mate[$k]->getKey(), $who);
    }

    private function refused(string $field, \Closure $do): void
    {
        try {
            $do();
            $this->fail('Not refused at '.$field);
        } catch (MessException $e) {
            $this->assertSame($field, $e->field, $e->getMessage());
        }
    }

    public function test_each_in_turn_and_who_is_away_or_gone_is_passed(): void
    {
        $this->mate['tuhin']->forceFill(['left_on' => '2026-12-28'])->save();
        Meals::off($this->mess, $this->mate['karim'], '2026-12-26', '2026-12-27', null);
        $made = Turns::plan($this->mess, '2026-12-24', '2026-12-31', 2, $this->ids('rafiq', 'karim', 'tuhin', 'sohel'), false, $this->messUserId);
        $this->assertSame(['24-25 রফিক', '26-27 তুহিন', '28-29 সোহেল', '30-31 রফিক'], $this->plan());
        $this->assertSame([4, ['করিম']], [$made['made'], $made['passed']]);
        $this->assertTrue($this->mate['tuhin']->is(Turns::shopperOn($this->mess, '2026-12-27')));
        $this->assertNull(Turns::shopperOn($this->mess, '2027-01-01'));
        // Somebody who left is not proposed as who shops.
        $this->mate['tuhin']->forceFill(['left_on' => '2026-12-26'])->save();
        $this->assertNull(Turns::shopperOn($this->mess, '2026-12-27'));
    }

    public function test_planning_again_keeps_what_is_done_or_runs(): void
    {
        Turns::plan($this->mess, '2026-12-24', '2026-12-31', 2, $this->ids('rafiq', 'karim'), false, $this->messUserId);
        $this->messClock('2026-12-25 11:00');
        $this->refused('replace', fn () => Turns::plan($this->mess, '2026-12-25', '2026-12-31', 3, $this->ids('sohel', 'tuhin'), false, $this->messUserId));
        Turns::plan($this->mess, '2026-12-25', '2026-12-31', 3, $this->ids('sohel', 'tuhin'), true, $this->messUserId);
        $this->assertSame(['24-25 রফিক', '26-28 সোহেল', '29-31 তুহিন'], $this->plan());
        $this->refused('until', fn () => Turns::plan($this->mess, '2027-01-01', '2026-12-31', 1, $this->ids('sohel'), true, null));
        $this->refused('until', fn () => Turns::plan($this->mess, '2027-01-01', '2027-12-31', 1, $this->ids('sohel'), true, null));
        $this->refused('from', fn () => Turns::plan($this->mess, '2026-12-20', '2026-12-31', 1, $this->ids('sohel'), true, null));
        $this->refused('order', fn () => Turns::plan($this->mess, '2027-01-01', '2027-01-05', 1, [], true, null));
        $this->refused('order', fn () => Turns::plan($this->mess, '2027-01-01', '2027-01-05', 1, ['11111111-1111-4111-8111-111111111111'], true, null));
    }

    public function test_by_hand_change_swap_done_and_drop(): void
    {
        $a = Turns::add($this->mess, ...[...$this->ids('rafiq'), '2026-12-24', '2026-12-25', null]);
        $b = Turns::add($this->mess, ...[...$this->ids('karim'), '2026-12-26', '2026-12-26', null]);
        $this->refused('from_on', fn () => Turns::add($this->mess, ...[...$this->ids('sohel'), '2026-12-25', '2026-12-27', null]));
        $this->refused('until_on', fn () => Turns::add($this->mess, ...[...$this->ids('sohel'), '2026-12-29', '2026-12-28', null]));
        $this->refused('member_id', fn () => Turns::add($this->mess, ...[...$this->ids('sohel'), '2026-10-29', '2026-10-30', null]));
        Turns::swap($this->mess, $a, (string) $b->getKey());
        $this->assertSame(['24-25 করিম', '26-26 রফিক'], $this->plan());
        Turns::change($this->mess, $b->refresh(), $this->ids('sohel')[0], '2026-12-26', '2026-12-28');
        $this->assertSame(['24-25 করিম', '26-28 সোহেল'], $this->plan());
        $this->refused('form', fn () => Turns::done($this->mess, $b, true, null));
        Turns::done($this->mess, $a, true, $this->messUserId);
        $this->refused('form', fn () => Turns::change($this->mess, $a, $this->ids('tuhin')[0], '2026-12-24', '2026-12-24'));
        $this->refused('form', fn () => Turns::drop($this->mess, $a));
        $this->refused('other', fn () => Turns::swap($this->mess, $b, (string) $a->getKey()));
        Turns::done($this->mess, $a, false, null);
        Turns::drop($this->mess, $a);
        $this->assertSame(['26-28 সোহেল'], $this->plan());
    }

    public function test_the_pages(): void
    {
        $this->get(route('panel.mess_turns.index'))->assertOk()->assertSee(__('mess_turns.none'));
        $this->get(route('panel.mess_turns.plan'))->assertOk()->assertSee('করিম')->assertSee('2026-12-31');
        $order = array_combine($this->ids('rafiq', 'karim', 'sohel', 'tuhin'), ['২', '১', '৩', '']);
        $form = ['from' => '2026-12-24', 'until' => '2026-12-31', 'days' => '২', 'order' => $order, 'start' => $this->ids('sohel')[0]];
        $this->post(route('panel.mess_turns.plan.save'), $form)->assertSessionHasNoErrors()->assertRedirect(route('panel.mess_turns.index', ['month' => '2026-12']));
        $this->assertSame(['24-25 সোহেল', '26-27 করিম', '28-29 রফিক', '30-31 সোহেল'], $this->plan());
        $this->post(route('panel.mess_turns.plan.save'), $form)->assertSessionHasErrors('replace');
        $this->post(route('panel.mess_turns.plan.save'), ['days' => '০'] + $form)->assertSessionHasErrors('days');
        $first = MessTurn::query()->orderBy('from_on')->first();
        $this->get(route('panel.mess_turns.index'))->assertOk()->assertSee('বৃহস্পতিবার, ২৪ ডিসেম্বর')->assertSee(__('mess_turns.now'));
        $this->get(route('panel.mess_turns.edit', $first))->assertOk()->assertSee('করিম (');
        $this->put(route('panel.mess_turns.update', $first), ['member_id' => $this->ids('tuhin')[0], 'from_on' => '2026-12-24', 'until_on' => '2026-12-25'])->assertSessionHasNoErrors();
        $other = MessTurn::query()->orderBy('from_on')->skip(1)->first();
        $this->post(route('panel.mess_turns.swap', $first), ['other' => (string) $other->getKey()])->assertSessionHasNoErrors();
        $this->assertSame(['24-25 করিম', '26-27 তুহিন'], array_slice($this->plan(), 0, 2));
        $this->post(route('panel.mess_turns.done', $first), ['done' => 1])->assertSessionHasNoErrors();
        $this->get(route('panel.mess_turns.edit', $first))->assertRedirect();
        $this->get(route('panel.mess_turns.print', ['month' => '2026-12']))->assertOk()->assertSee('তুহিন')->assertDontSee('01711000');
        $this->delete(route('panel.mess_turns.destroy', $other))->assertRedirect();
        $this->assertCount(3, $this->plan());
        $this->post(route('panel.mess_turns.store'), ['member_id' => $this->ids('tuhin')[0], 'from_on' => '2026-12-26', 'until_on' => '2026-12-27'])->assertSessionHasNoErrors();
        $this->assertCount(4, $this->plan());
        $this->get(route('panel.mess_turns.create'))->assertOk()->assertSee('value="2027-01-01"', false);

        // The next plan begins after the last turn, with who comes after its member.
        $this->get(route('panel.mess_turns.plan'))->assertOk()->assertSee('value="2027-01-01"', false)->assertSee('<option value="'.$this->ids('karim')[0].'" selected>', false);
    }

    public function test_the_evening_before_one_notice_to_who_has_a_login(): void
    {
        Turns::add($this->mess, ...[...$this->ids('rafiq'), '2026-12-25', '2026-12-26', null]);
        $this->messClock('2026-12-24 19:00');
        $this->assertSame(1, TurnNews::run());
        $this->assertSame(0, TurnNews::run());
        $rows = DB::table('notifications')->where('type', 'mess.turn')->where('channel', 'in_app')->get();
        $this->assertCount(1, $rows);
        $this->assertSame([(string) $this->rafiqUser->getKey(), '/panel/my_mess'], [$rows[0]->user_id, $rows[0]->url]);
        $this->assertStringContainsString('২৫ ডিসেম্বর', $rows[0]->body);
        $this->assertStringNotContainsString('রফিক', $rows[0]->title.$rows[0]->body);
        // Who has no login is told nothing; a turn handed to somebody else is told anew.
        Turns::add($this->mess, ...[...$this->ids('karim'), '2026-12-27', '2026-12-27', null]);
        $this->messClock('2026-12-26 19:00');
        $this->assertSame(0, TurnNews::run());
        Turns::change($this->mess, MessTurn::query()->where('from_on', '2026-12-27')->first(), $this->ids('rafiq')[0], '2026-12-27', '2026-12-27');
        $this->assertSame(1, TurnNews::run());
        $this->assertSame(0, DB::table('sms_messages')->count());
    }

    public function test_another_mess_cannot_be_reached(): void
    {
        $turn = Turns::add($this->mess, ...[...$this->ids('rafiq'), '2026-12-25', '2026-12-26', null]);
        ['business' => $other] = $this->signInOwner('mess');
        $this->get(route('panel.mess_turns.edit', $turn))->assertNotFound();
        $this->delete(route('panel.mess_turns.destroy', $turn))->assertNotFound();
        $this->post(route('panel.mess_turns.done', $turn), ['done' => 1])->assertNotFound();
        $this->post(route('panel.mess_turns.store'), ['member_id' => $this->ids('karim')[0], 'from_on' => '2026-12-24', 'until_on' => '2026-12-24'])->assertSessionHasErrors('member_id');
        $this->post(route('panel.mess_meals.save'), ['day' => '2026-12-24', 'was' => '{}', 'end' => 1, 'meals' => [$this->ids('karim')[0] => ['own' => ['lunch' => '1']]]])->assertSessionHasErrors('form');
        $this->get(route('panel.mess_meals.index'))->assertOk()->assertDontSee('করিম')->assertSee(__('mess_meals.sheet.nobody_yet'));
        $this->assertNull(Turns::shopperOn($other, '2026-12-25'));
        $this->assertSame(1, MessTurn::query()->withoutGlobalScope('business')->count());
    }
}
