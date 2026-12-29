<?php

namespace App\Modules\ChamberSerials\Tests;

use App\Modules\ChamberPatients\Tests\PatientSetup;
use App\Modules\ChamberSerials\Support\Hours;
use App\Modules\ChamberSerials\Support\Serials;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** M76.01 When the doctor sits, days off, and what becomes of the serials. Added by hand (batch 44). */
class HoursTest extends TestCase
{
    use PatientSetup;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpChamber();
    }

    public function test_a_sitting_with_a_most_and_minutes(): void
    {
        $this->whole($this->get(route('panel.chamber_hours.index')))->assertSee('এখনো কোনো সময় লেখা নেই');
        $this->whole($this->get(route('panel.chamber_hours.create')));
        $form = ['weekdays' => ['tue', 'thu'], 'from' => '১৭:০০', 'until' => '২১:০০', 'max' => '২', 'minutes' => '১০', 'starts_on' => '2027-01-12'];
        $this->post(route('panel.chamber_hours.store'), ['weekdays' => []] + $form)->assertSessionHasErrors('weekdays');
        $this->post(route('panel.chamber_hours.store'), ['until' => '16:00'] + $form)->assertSessionHasErrors('until');
        $this->post(route('panel.chamber_hours.store'), $form)->assertSessionHasNoErrors();
        $this->post(route('panel.chamber_hours.store'), $form)->assertSessionHasNoErrors();
        $sitting = Hours::all($this->chamber)->sole();
        $this->post(route('panel.chamber_hours.store'), ['from' => '20:00', 'until' => '22:00'] + $form)->assertSessionHasErrors('from');

        $one = Hours::on($this->chamber, '2027-01-12')->sole();
        $this->assertSame(['17:00', '21:00', 2, 10, false], [$one->from, $one->until, $one->max, $one->minutes, $one->off]);
        $this->assertCount(0, Hours::on($this->chamber, '2027-01-13'));

        $first = $this->give();
        $second = $this->give();
        $this->assertSame([(string) $sitting->getKey(), '17:00', '17:10'], [$second->schedule_id, $second->from_time, Serials::about($second, Serials::minutes($second))]);
        $this->assertTrue($this->not('full', fn () => $this->give())->asks);
        $this->whole($this->followingRedirects()->from(route('panel.chamber_serials.index'))->post(route('panel.chamber_serials.store'), ['day' => '2027-01-12', 'kind' => 'old', 'came' => 'here']))->assertSee('name="sure"', false)->assertSee('২ টি সিরিয়াল দেওয়া হয়ে গেছে');
        $this->followRedirects = false;
        $this->assertSame(3, $this->give(['sure' => true])->number);
        $this->assertSame(1, $first->number);
        $this->whole($this->get(route('panel.chamber_serials.index')))->assertSee('২ টির মধ্যে ৩ টি দেওয়া')->assertSee('আনুমানিক');
        $this->whole($this->get(route('panel.chamber_serials.book', ['day' => '2027-01-14'])));
        // After the end of the sitting it is asked too.
        $this->clock('2027-01-12 21:30');
        $this->not('past', fn () => $this->give());
        // A day without hours has serials without a time.
        $this->assertSame('', $this->give(['day' => '2027-01-13'])->from_time);
    }

    public function test_two_sittings_count_on_their_own(): void
    {
        $this->hours();
        $morning = $this->hours(['from' => '10:00', 'until' => '12:00']);
        // Today at six it is the one of now; on another day somebody says which.
        $this->assertSame(['17:00', 1], [$this->give()->from_time, $this->give(['sitting' => (string) $morning->getKey(), 'sure' => true])->number]);
        $this->not('sitting', fn () => $this->give(['day' => '2027-01-14']));
        $this->assertSame(['10:00', 1], [($s = $this->give(['day' => '2027-01-14', 'sitting' => (string) $morning->getKey()]))->from_time, $s->number]);
        $this->assertSame(['10:00', '17:00'], Serials::day($this->chamber, '2027-01-14')->pluck('from')->all());
        $this->post(route('panel.chamber_serials.move', $s), ['day' => '2027-01-16', 'what' => 'move'])->assertSessionHasErrors('sitting');
        $this->whole($this->get(route('panel.chamber_serials.show', $s)));
    }

    public function test_a_day_off_is_refused_and_said_before(): void
    {
        $sitting = $this->hours();
        $serial = $this->give(['day' => '2027-01-14', 'by_phone' => true]);
        $form = ['day' => '2027-01-14', 'what' => 'off', 'why' => 'ছুটি'];
        $this->whole($this->get(route('panel.chamber_hours.day', ['day' => '2027-01-14'])));
        $this->post(route('panel.chamber_hours.off'), ['why' => ''] + $form + ['sure' => '1'])->assertSessionHasErrors('why');
        $this->post(route('panel.chamber_hours.off'), $form)->assertSessionHasErrors('sure');
        $this->post(route('panel.chamber_hours.off'), $form + ['sure' => '1'])->assertSessionHasNoErrors();
        $this->assertStringContainsString('ছুটি', $this->not('off', fn () => $this->give(['day' => '2027-01-14', 'sure' => true]))->userMessage());
        // The serial stays, to be moved by hand.
        $this->assertSame('booked', $serial->refresh()->state);
        $this->whole($this->get(route('panel.chamber_serials.book', ['day' => '2027-01-14'])))->assertSee('বসবেন না');
        $this->whole($this->get(route('panel.chamber_hours.index')))->assertSee('ছুটি');
        $this->post(route('panel.chamber_hours.back', $sitting), ['day' => '2027-01-14'])->assertSessionHasNoErrors();
        $this->assertSame(2, $this->give(['day' => '2027-01-14'])->number);

        // Some days at once.
        $this->post(route('panel.chamber_hours.off'), ['day' => '2027-01-16', 'last' => '2027-01-19', 'what' => 'off', 'why' => 'বাইরে আছেন'])->assertSessionHasNoErrors();
        $this->assertCount(4, Hours::changes($this->chamber, '2027-01-12'));
    }

    public function test_serials_go_along_with_another_time(): void
    {
        $sitting = $this->hours();
        $day = $this->give(['day' => '2027-01-14', 'by_phone' => true]);
        $fri = $this->give(['day' => '2027-01-13', 'by_phone' => true]);
        $this->post(route('panel.chamber_hours.off'), ['day' => '2027-01-14', 'what' => 'moved', 'from' => '১৮:৩০', 'until' => '২১:০০'])->assertSessionHasNoErrors();
        $this->assertSame('18:30', $day->refresh()->from_time);
        $this->assertSame(2, $this->give(['day' => '2027-01-14'])->number);

        // From Wednesday on the doctor sits on Wednesdays only, at six.
        $form = ['weekdays' => ['wed'], 'from' => '18:00', 'until' => '20:00', 'starts_on' => '2027-01-13'];
        $this->put(route('panel.chamber_hours.update', $sitting), $form)->assertSessionHasErrors('sure');
        $this->whole($this->get(route('panel.chamber_hours.edit', $sitting)));
        $this->put(route('panel.chamber_hours.update', $sitting), $form + ['sure' => '1'])->assertSessionHasNoErrors();
        $new = Hours::all($this->chamber, '2027-01-13')->sole();
        $this->assertSame([(string) $new->getKey(), '18:00'], [$fri->refresh()->schedule_id, $fri->from_time]);
        $board = Serials::day($this->chamber, '2027-01-14')->sole();
        $this->assertSame(['18:30', null, 2], [$board->from, $board->until, $board->taken]);
        $this->whole($this->get(route('panel.chamber_serials.book', ['day' => '2027-01-14'])))->assertSee('এই সময় এখন আর নেই');
        // Today is as it was.
        $this->assertSame('17:00', Hours::on($this->chamber, '2027-01-12')->sole()->from);

        $this->post(route('panel.chamber_hours.stop', $new), ['last' => '2027-01-12'])->assertSessionHasErrors('sure');
        $this->post(route('panel.chamber_hours.stop', $new), ['last' => '2027-01-20'])->assertSessionHasNoErrors();
        $this->assertCount(0, Hours::on($this->chamber, '2027-01-27'));
    }

    public function test_only_who_may_sets_the_hours(): void
    {
        $sitting = $this->hours();
        $this->asChamberStaff();
        $this->get(route('panel.chamber_hours.index'))->assertForbidden();
        $this->signInOwner('doctor');
        $this->get(route('panel.chamber_hours.edit', $sitting))->assertNotFound();
        $this->withSession(['locale' => 'en']);

        foreach (['index', 'create', 'day'] as $page) {
            $this->whole($this->get(route('panel.chamber_hours.'.$page)));
        }
    }
}
