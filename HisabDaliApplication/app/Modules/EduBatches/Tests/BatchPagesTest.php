<?php

namespace App\Modules\EduBatches\Tests;

use App\Modules\EduBatches\Models\EduBatch;
use App\Modules\EduBatches\Models\EduTeacher;
use App\Modules\EduBatches\Support\Lessons;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

/** M74.01 The pages: Bangla digits, the yes, who may do what, another business, English, no student on paper. Added by hand (batch 43). */
class BatchPagesTest extends TestCase
{
    use BatchSetup;
    use RefreshDatabase;

    public function test_a_batch_and_its_time_written_with_bangla_digits(): void
    {
        $this->post(route('panel.coaching_batches.store'), ['form_key' => (string) Str::uuid(), 'name' => 'SSC ২০২৭ গণিত', 'subject' => 'গণিত', 'starts_on' => '২০২৭-০১-০২', 'ends_on' => '', 'seats' => '৩০'])->assertSessionHasNoErrors()->assertRedirect();
        $a = EduBatch::query()->withoutGlobalScopes()->firstOrFail();
        $this->assertSame([30, '2027-01-02'], [$a->group->seats, $a->starts_on->toDateString()]);
        $url = route('panel.coaching_batches.lessons.store', $a);
        $form = ['weekdays' => ['sat', 'wed'], 'from' => '১৭:০০', 'until' => '18:30', 'room' => '১', 'teacher' => '', 'starts_on' => '২০২৭-০১-১২', 'ends_on' => ''];
        $this->post($url, $form)->assertSessionHasNoErrors()->assertRedirect(route('panel.coaching_batches.show', $a));
        $this->get(route('panel.coaching_batches.show', $a))->assertOk()->assertSee('শনি, বুধ · বিকাল ৫:০০ থেকে সন্ধ্যা ৬:৩০ · রুম ১');

        // The room is taken: said, then saved with a yes.
        $b = $this->batch('Batch B');
        $url = route('panel.coaching_batches.lessons.store', $b);
        $this->followRedirects($this->from(route('panel.coaching_batches.lessons.create', $b))->post($url, $form))->assertOk()->assertSee('রুম ১-এ')->assertSee('name="same"', false);
        $this->post($url, $form + ['same' => '1'])->assertSessionHasNoErrors();
        $this->assertCount(2, $this->dayList('2027-01-13'));
        // Nothing sent, a wrong day, a list where a word belongs.
        $this->post($url, [])->assertSessionHasErrors(['weekdays', 'from', 'until', 'starts_on']);
        $this->post($url, ['weekdays' => ['xyz'], 'room' => ['a']] + $form)->assertSessionHasErrors(['weekdays.0', 'room']);
        $this->post(route('panel.coaching_batches.store'), ['form_key' => (string) Str::uuid(), 'name' => '', 'starts_on' => 'x', 'seats' => '0'])->assertSessionHasErrors(['name', 'starts_on', 'seats']);
    }

    public function test_changing_moving_and_stopping_through_the_pages(): void
    {
        $a = $this->batch();
        $s = $this->lesson($a);
        $this->put(route('panel.coaching_batches.lessons.update', $s), ['weekdays' => ['sun'], 'from' => '10:00', 'until' => '11:00', 'starts_on' => '2027-01-16'])->assertSessionHasNoErrors();
        $this->assertSame(['10:00 Batch A'], $this->dayList('2027-01-17'));
        $new = Lessons::of($a)->last();
        $this->post(route('panel.coaching_batches.lessons.off', $new), ['day' => '2027-01-17', 'why' => 'Holiday', 'what' => 'move', 'new_day' => '2027-01-18', 'new_from' => '10:00', 'new_until' => '11:00'])->assertSessionHasNoErrors();
        $this->assertSame(['10:00 Batch A'], $this->dayList('2027-01-18'));
        $this->post(route('panel.coaching_batches.lessons.off', $new), ['day' => '2027-01-24', 'why' => 'Holiday', 'what' => 'move'])->assertSessionHasErrors(['new_day', 'new_from', 'new_until']);
        $this->post(route('panel.coaching_batches.lessons.back', $new), ['day' => '2027-01-17'])->assertSessionHasNoErrors();
        $this->assertSame([], $this->dayList('2027-01-18'));
        $this->post(route('panel.coaching_batches.closed'), ['day' => '২০২৭-০১-১৭', 'why' => 'ছুটি'])->assertSessionHasNoErrors();
        $this->get(route('panel.coaching_batches.today', ['day' => '2027-01-17']))->assertOk()->assertSee('এই দিন সব ক্লাস বন্ধ: ছুটি');
        $this->post(route('panel.coaching_batches.opened'), ['day' => '2027-01-17'])->assertRedirect();
        $this->post(route('panel.coaching_batches.lessons.stop', $new), ['last' => '2027-01-17'])->assertSessionHasNoErrors();
        $this->assertSame([], $this->dayList('2027-01-24'));
        // Ending asks first when students are in it.
        $this->admit($a->group, 'Student One');
        $end = route('panel.coaching_batches.finish', $a);
        $this->followRedirects($this->from(route('panel.coaching_batches.show', $a))->post($end, ['day' => '2027-01-12']))->assertSee('১ জন ছাত্র আছে')->assertSee('name="same"', false);
        $this->post($end, ['day' => '২০২৭-০১-১২', 'same' => '1'])->assertSessionHasNoErrors();
        $this->get(route('panel.coaching_batches.show', $a))->assertOk()->assertSee('Student One');
        $this->post(route('panel.coaching_batches.reopen', $a), ['reason' => 'ভুল হয়েছিল', 'students' => '1'])->assertSessionHasNoErrors();
        $this->assertSame(EduBatch::RUNNING, $a->fresh()->state);
    }

    public function test_teachers_through_the_pages(): void
    {
        $this->post(route('panel.coaching_teachers.store'), ['name' => 'নমুনা শিক্ষক', 'mobile' => '০১৭১১০০৭৭৭৭', 'subject' => 'গণিত'])->assertSessionHasNoErrors();
        $t = EduTeacher::query()->withoutGlobalScopes()->firstOrFail();
        $this->assertSame('+8801711007777', $t->party->mobile);
        $this->post(route('panel.coaching_teachers.store'), ['name' => ''])->assertSessionHasErrors('name');
        $this->put(route('panel.coaching_teachers.update', $t), ['name' => 'নমুনা শিক্ষিকা', 'mobile' => '', 'subject' => ''])->assertSessionHasNoErrors();
        $this->post(route('panel.coaching_teachers.here', $t), ['here' => '0'])->assertRedirect();
        $this->get(route('panel.coaching_teachers.index'))->assertOk()->assertSee('নমুনা শিক্ষিকা')->assertSee('এখন পড়ান না');
    }

    public function test_every_page_in_english(): void
    {
        $t = $this->teacher();
        $a = $this->batch(more: ['seats' => 1, 'ends_on' => '2027-01-05']);
        $s = $this->lesson($a, more: ['room' => '1', 'teacher' => $t->party_id]);
        Lessons::off($s, '2027-01-13', 'Holiday', ['day' => '2027-01-14', 'from' => '09:00', 'until' => '10:00', 'room' => '2']);
        $this->admit($a->group, 'Student One', 5);
        $gone = $this->batch('Batch B');
        \App\Modules\EduBatches\Support\Batches::cancel($gone, 'Nobody came');
        $this->batch('Batch C', ['starts_on' => '2027-02-01']);

        foreach ([['index'], ['index', ['over' => 1]], ['create'], ['show', $a], ['show', $gone], ['edit', $a], ['week'], ['week', ['by' => 'room']], ['today'], ['today', ['day' => '2027-01-14']], ['print'], ['lessons.create', $a], ['lessons.edit', $s], ['lessons.day', $s]] as $p) {
            $this->english(route('panel.coaching_batches.'.$p[0], $p[1] ?? []));
        }

        $this->english(route('panel.coaching_teachers.index'));
        $this->english(route('panel.coaching_teachers.create'));
        $this->english(route('panel.coaching_teachers.edit', $t));
        // On paper stands no student and no mobile.
        $paper = $this->english(route('panel.coaching_batches.print', ['batch' => $a->id]));
        $this->assertStringContainsString('Teacher One', $paper);
        $this->assertStringNotContainsString('Student One', $paper);
        $this->assertSame(0, preg_match('/01711\d{6}/', $paper));
    }

    public function test_who_may_do_what_and_another_business(): void
    {
        $a = $this->batch();
        $s = $this->lesson($a);
        $this->admit($a->group, 'Student One');
        $this->asEduStaff('data_entry', only: ['education.coaching.batch.view']);
        $this->get(route('panel.coaching_batches.show', $a))->assertOk()->assertDontSee('Student One')->assertDontSee(route('panel.coaching_batches.lessons.create', $a))->assertDontSee('এই ব্যাচের ফি');
        $this->get(route('panel.coaching_batches.week'))->assertOk();
        $this->get(route('panel.coaching_batches.create'))->assertForbidden();
        $this->post(route('panel.coaching_batches.finish', $a), ['day' => '2027-01-12', 'same' => 1])->assertForbidden();
        $this->post(route('panel.coaching_batches.lessons.off', $s), ['day' => '2027-01-13', 'why' => 'x'])->assertForbidden();
        $this->get(route('panel.coaching_teachers.create'))->assertForbidden();
        $this->asEduStaff('viewer', only: ['core.party.party.view']);
        $this->get(route('panel.coaching_batches.index'))->assertForbidden();
        // A school has no batches, and another centre does not see this one.
        $this->openHouse('school');
        $this->get(route('panel.coaching_batches.index'))->assertRedirect();
        ['business' => $other] = $this->signInOwner('coaching');
        $this->get(route('panel.coaching_batches.index'))->assertOk()->assertDontSee('Batch A');
        $this->get(route('panel.coaching_batches.show', $a))->assertNotFound();
        $this->get(route('panel.coaching_batches.lessons.edit', $s))->assertNotFound();
        $this->post(route('panel.coaching_batches.cancel', $a), ['reason' => 'why not'])->assertNotFound();
    }

    public function test_the_first_page_shows_buttons_steps_and_todays_lessons(): void
    {
        $this->get(route('panel.home'))->assertOk()->assertSee('প্রথম ব্যাচ খুলুন')->assertSee(route('panel.coaching_batches.today'))->assertDontSee(__('panel.dashboard.q_sale'));
        $a = $this->batch();
        $this->lesson($a, ['tue'], '17:00', '18:00', ['room' => '1']);
        $this->admit($a->group, 'Student One');
        $html = $this->get(route('panel.home'))->assertOk()->assertSee('Batch A · রুম ১')->assertSee('বিকাল ৫:০০')->assertDontSee('Student One');
        $html->assertSee('ছাত্রছাত্রী');
        $this->asEduStaff('data_entry', only: ['education.coaching.batch.view']);
        $this->get(route('panel.home'))->assertOk()->assertSee('Batch A · রুম ১')->assertDontSee('ফি নিন');
        $this->openHouse('school');
        $this->get(route('panel.home'))->assertOk()->assertSee('ক্লাসগুলো লিখুন')->assertDontSee(__('panel.dashboard.q_sale'));
    }
}
