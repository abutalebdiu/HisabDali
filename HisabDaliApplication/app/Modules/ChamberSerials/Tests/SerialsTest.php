<?php

namespace App\Modules\ChamberSerials\Tests;

use App\Modules\ChamberPatients\Models\ChamberPatient;
use App\Modules\ChamberPatients\Tests\PatientSetup;
use App\Modules\ChamberSerials\Models\ChamberSerial;
use App\Modules\ChamberSerials\Support\Serials;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/** M76.01 Serials: numbers, the queue, moving, coming again, and no name anywhere it may not be. Added by hand (batch 44). */
class SerialsTest extends TestCase
{
    use PatientSetup;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpChamber();
    }

    /** @param array<string, mixed> $more */
    private function desk(array $more = []): TestResponse
    {
        return $this->post(route('panel.chamber_serials.store'), $more + ['day' => '2027-01-12', 'kind' => 'new', 'came' => 'here', 'form_key' => (string) Str::uuid()]);
    }

    private function withoutFollowing(): void
    {
        $this->followRedirects = false;
    }

    public function test_numbers_run_and_a_form_sent_twice_gives_one(): void
    {
        $key = (string) Str::uuid();
        $this->whole($this->get(route('panel.chamber_serials.index')))->assertSee('শুধু নম্বর দিয়ে')->assertDontSee('name="name"', false)->assertDontSee('name="mobile"', false);
        $this->desk(['form_key' => $key])->assertSessionHasNoErrors()->assertRedirect(route('panel.chamber_serials.index'));
        $this->desk(['form_key' => $key])->assertSessionHasNoErrors();
        $this->desk(['kind' => 'report', 'came' => 'phone', 'day' => '২০২৭-০১-১২'])->assertSessionHasNoErrors();
        $this->assertSame([[1, 'new', 'waiting', false], [2, 'report', 'booked', true]], Serials::query($this->chamber)->orderBy('number')->get()->map(fn ($s) => [$s->number, $s->kind, $s->state, $s->by_phone])->all());
        [$one, $two] = Serials::query($this->chamber)->orderBy('number')->get()->all();
        $this->assertSame(['সিরিয়াল ১', 'সিরিয়াল ১, ১২-০১-২০২৭', 'Serial 2'], [$one->label(), $one->plain(), $two->label('en')]);

        // A cancelled number is not given again.
        Serials::cancel($two, 'patient', $this->by());
        $this->assertSame(3, $this->give()->number);
        // Another day begins with one; a time that is over is asked first.
        $this->assertSame(1, $this->give(['day' => '2027-01-14'])->number);
        $this->assertTrue($this->not('past', fn () => $this->give(['day' => '2027-01-10']))->asks);
        $this->assertSame('waiting', $this->give(['day' => '2027-01-10', 'sure' => true])->state);
        $this->not('old', fn () => $this->give(['day' => '2026-12-01', 'sure' => true]));
        $this->not('far', fn () => $this->give(['day' => '2027-12-01']));
        $this->not('kind', fn () => $this->give(['kind' => 'fever']));
        $this->desk(['kind' => 'fever'])->assertSessionHasErrors('kind');
    }

    public function test_two_people_at_once_get_two_numbers(): void
    {
        $serial = $this->give();
        // One writer at a time: the lock of the chamber is held until everything is written.
        $this->assertGreaterThan(0, DB::table('pg_locks')->where('locktype', 'advisory')->whereRaw('pid = pg_backend_pid()')->count());

        try {
            DB::transaction(fn () => $serial->replicate(['form_key'])->forceFill(['form_key' => null])->save());
            $this->fail('The same number twice.');
        } catch (UniqueConstraintViolationException) {
            $this->assertSame(2, $this->give()->number);
        }
    }

    public function test_the_queue_goes_on_with_one_press(): void
    {
        foreach (range(1, 4) as $i) {
            $this->give(['by_phone' => $i === 2]);
        }

        [$one, $two, $three, $four] = Serials::query($this->chamber)->orderBy('number')->get()->all();
        $next = fn (?ChamberSerial $seen = null) => $this->post(route('panel.chamber_serials.next'), ['day' => '2027-01-12', 'from' => '', 'seen' => $seen?->getKey()])->assertSessionHasNoErrors();
        $states = fn () => Serials::query($this->chamber)->orderBy('number')->pluck('state')->all();
        $next();
        $this->assertSame(['in', 'booked', 'waiting', 'waiting'], $states());
        // The second press of the same page does nothing.
        $next();
        $this->assertSame(['in', 'booked', 'waiting', 'waiting'], $states());
        $this->whole($this->get(route('panel.chamber_serials.index')))->assertSee('পরের জন');
        // Two is not here yet: three goes in. He comes later and is next.
        $next($one);
        $this->assertSame(['done', 'booked', 'in', 'waiting'], $states());
        $this->post(route('panel.chamber_serials.step', $two), ['to' => 'waiting'])->assertSessionHasNoErrors();
        $next($three);
        $this->assertSame(['done', 'in', 'done', 'waiting'], $states());
        $this->assertNotNull($three->refresh()->done_at);

        // A wrong press is taken back, once.
        $this->post(route('panel.chamber_serials.step', $four), ['to' => 'absent']);
        $this->post(route('panel.chamber_serials.undo', $four))->assertSessionHasNoErrors();
        $this->assertSame(['waiting', null, null], [$four->refresh()->state, $four->before, $four->ended_at]);
        $this->post(route('panel.chamber_serials.undo', $four))->assertSessionHasErrors('form');
        $this->not('way', fn () => Serials::step($one, 'absent', $this->by()));
        $next($two);
        $next($four);
        $this->assertSame(['done', 'done', 'done', 'done'], $states());
        $this->post(route('panel.chamber_serials.step', $this->give(['day' => '2027-01-20'])), ['to' => 'in'])->assertSessionHasErrors('form');
        $this->assertSame(0, DB::table('audit_logs')->where('event', 'like', 'health.chamber.serial.%')->whereRaw("coalesce(summary, '') !~ 'সিরিয়াল'")->count());
    }

    public function test_to_another_day_and_coming_again(): void
    {
        $this->openGate();
        $p = $this->patient();
        $serial = $this->give(['patient' => (string) $p->getKey()]);
        $key = (string) Str::uuid();

        foreach ([1, 2] as $i) {
            $this->post(route('panel.chamber_serials.move', $serial), ['day' => '২০২৭-০১-১৪', 'form_key' => $key, 'what' => 'move'])->assertSessionHasNoErrors();
        }

        $new = Serials::query($this->chamber)->where('day', '2027-01-14')->sole();
        $this->assertSame(['booked', 1, (string) $p->getKey()], [$new->state, $new->number, $new->patient_id]);
        $this->assertSame('cancelled', $serial->refresh()->state);
        // The old one does not come back beside the new one.
        $this->not('nothing', fn () => Serials::undo($serial, $this->by()));
        $this->not('same_day', fn () => Serials::move($new, '2027-01-14', [], $this->by()));

        $seen = Serials::step($this->give(['patient' => (string) $p->getKey()]), 'done', $this->by());
        $this->whole($this->get(route('panel.chamber_serials.show', $seen)))->assertSee('আবার আসবেন');
        $this->post(route('panel.chamber_serials.again', $seen), ['day' => '2027-01-26', 'what' => 'again', 'form_key' => (string) Str::uuid()])->assertSessionHasNoErrors();
        $again = Serials::query($this->chamber)->where('day', '2027-01-26')->sole();
        $this->assertSame(['old', 'booked', (string) $seen->getKey(), (string) $p->getKey()], [$again->kind, $again->state, $again->follows_id, $again->patient_id]);
        $this->not('follow', fn () => $this->give(['day' => '2027-01-12', 'follows' => (string) $seen->getKey()]));
        $this->whole($this->get(route('panel.chamber_serials.coming')))->assertSee('২৬-০১-২০২৭')->assertSee('নমুনা রহিমা');
        $this->clock('2027-01-28 18:00');
        $this->whole($this->get(route('panel.chamber_serials.coming')))->assertSee('আসার কথা ছিল');

        // While the gate is shut a follow-up has no patient.
        $this->shutGate();
        $this->assertNull($this->give(['day' => '2027-02-02', 'follows' => (string) $seen->getKey()])->patient_id);
        $this->whole($this->get(route('panel.chamber_serials.coming')))->assertDontSee('রহিমা');
    }

    public function test_a_serial_with_a_fee_is_not_cancelled(): void
    {
        $serial = $this->give();
        Serials::step($serial, 'done', $this->by());
        $this->took($serial->refresh());
        $this->not('has_fee', fn () => Serials::cancel($serial, 'other', $this->by()));
        $this->assertSame('done', $serial->refresh()->state);
        $this->whole($this->get(route('panel.chamber_serials.index')));
    }

    public function test_the_desk_writes_name_and_consent_with_the_serial(): void
    {
        $name = ['name' => 'নমুনা রহিমা', 'mobile' => '০১৭১১০০০০০১', 'how' => 'present', 'given_by' => 'patient'];
        // Shut: refused, not dropped in silence.
        $this->desk($name + ['agreed' => '1'])->assertSessionHasErrors('name');
        $this->openGate();
        $this->whole($this->get(route('panel.chamber_serials.index')))->assertSee('name="mobile"', false);
        $this->desk($name)->assertSessionHasErrors('how');
        $this->assertSame([0, 0], [ChamberPatient::query()->withoutGlobalScopes()->count(), Serials::query($this->chamber)->count()]);
        // What was typed comes back, but does not stand readable in the session.
        $this->assertStringNotContainsString('রহিমা', serialize(session()->all()));
        $this->desk($name + ['agreed' => '1'])->assertSessionHasNoErrors();
        $p = ChamberPatient::query()->withoutGlobalScopes()->sole();
        $this->assertSame((string) $p->getKey(), Serials::query($this->chamber)->sole()->patient_id);

        // The same person again: the same patient, a second serial at that time is asked first.
        $this->desk($name)->assertSessionHasErrors('sure');
        $this->desk($name + ['sure' => '1'])->assertSessionHasNoErrors();
        $this->assertSame([1, 2], [ChamberPatient::query()->withoutGlobalScopes()->count(), Serials::query($this->chamber)->count()]);

        // Another name on this mobile: the desk says who it is.
        $son = ['name' => 'নমুনা রাফি', 'given_by' => 'guardian'] + $name + ['agreed' => '1'];
        $this->whole($this->followingRedirects()->from(route('panel.chamber_serials.index'))->desk($son))->assertSee('এই মোবাইলে আগে থেকে')->assertSee('রোগী নং ১')->assertSee('নমুনা রাফি');
        $this->withoutFollowing();
        $this->desk($son + ['again' => '1'])->assertSessionHasNoErrors();
        $this->assertSame(2, ChamberPatient::query()->withoutGlobalScopes()->count());
        // Found by the mobile alone.
        $this->desk(['mobile' => '01711000001'])->assertSessionHasErrors('family');
        $this->assertNowhere('রহিমা', 'রাফি', '1711000001');
    }

    public function test_no_name_where_it_may_not_be(): void
    {
        $this->openGate();
        $p = $this->patient();
        $serial = $this->give(['patient' => (string) $p->getKey()]);
        $later = $this->give(['day' => '2027-01-14', 'patient' => (string) $p->getKey(), 'by_phone' => true]);
        $pages = ['index' => [], 'book' => ['day' => '2027-01-14'], 'coming' => [], 'print' => [], 'show' => $serial];

        foreach (['bn', 'en'] as $locale) {
            $this->withSession(['locale' => $locale]);

            foreach ($pages as $page => $with) {
                $page === 'coming' ? $this->whole($this->get(route('panel.chamber_serials.'.$page, $with))) : $this->whole($this->get(route('panel.chamber_serials.'.$page, $with)))->assertSee('নমুনা রহিমা');
            }

            // The screen is for everybody: never a name.
            $this->whole($this->get(route('panel.chamber_serials.screen')))->assertSee('http-equiv="refresh"', false)->assertDontSee('রহিমা');
        }

        $this->withSession(['locale' => 'bn']);
        // Somebody who gives serials and may not see patients.
        $this->asChamberStaff(without: ['health.chamber.patient.view', 'health.chamber.patient.manage', 'health.chamber.message.send']);

        foreach ($pages + ['screen' => []] as $page => $with) {
            $this->whole($this->get(route('panel.chamber_serials.'.$page, $with)))->assertDontSee('রহিমা')->assertDontSee('1711000001')->assertDontSee('name="name"', false);
        }

        $this->get(route('panel.chamber_serials.index', ['patient' => $p->id]))->assertDontSee('রহিমা');
        $this->desk(['name' => 'নমুনা কেউ', 'agreed' => '1', 'how' => 'present', 'given_by' => 'patient'])->assertSessionHasErrors('name');
        $this->get(route('panel.chamber_serials.sms', $later))->assertForbidden();

        // The owner, while it is shut again.
        $this->asDoctor();
        $this->shutGate();

        foreach ($pages + ['screen' => []] as $page => $with) {
            $this->whole($this->get(route('panel.chamber_serials.'.$page, $with)))->assertDontSee('রহিমা');
        }

        // Who only looks on, and another chamber.
        $this->asChamberStaff('viewer');
        $this->get(route('panel.chamber_serials.index'))->assertForbidden();
        $this->signInOwner('doctor');
        $this->get(route('panel.chamber_serials.show', $serial))->assertNotFound();
        $this->post(route('panel.chamber_serials.cancel', $serial), ['why' => 'other'])->assertNotFound();
        $this->assertSame('waiting', $serial->refresh()->state);
    }
}
