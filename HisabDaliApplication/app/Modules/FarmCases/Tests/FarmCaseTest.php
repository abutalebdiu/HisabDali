<?php

namespace App\Modules\FarmCases\Tests;

use App\Http\Middleware\AdminAccess;
use App\Models\Business;
use App\Models\User;
use App\Modules\CropPhotos\Models\CropPhoto;
use App\Modules\CropPhotos\Support\PlantLooks;
use App\Modules\DataExports\Support\ExportSets;
use App\Modules\FarmCases\Database\Seeders\FarmCaseDemoSeeder;
use App\Modules\FarmCases\Models\FarmCase;
use App\Modules\FarmCases\Models\FarmCaseMessage;
use App\Modules\FarmCases\Models\FarmCasePhoto;
use App\Modules\FarmCases\Support\CaseException;
use App\Modules\FarmCases\Support\CaseJobs;
use App\Modules\FarmCases\Support\Cases;
use App\Modules\FarmCases\Support\CaseSettings;
use App\Modules\FarmCases\Support\CaseWords;
use App\Modules\FarmKnowledge\Database\Seeders\KnowledgeDemoSeeder;
use App\Modules\FarmKnowledge\Support\Entries;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/** M27.04 Questions of farmers to an expert, both sides, limits, privacy and what happens by itself. Added by hand (batch 25). */
class FarmCaseTest extends TestCase
{
    use FarmAdviceTestSetup;
    use RefreshDatabase;

    /** An admin who holds the role of the farm expert; the farmer stays signed in. */
    private function expert(): User
    {
        $user = $this->signInAdmin(['agronomist']);
        $this->asFarmer();

        return $user;
    }

    private function send(array $with = []): TestResponse
    {
        return $this->post(route('panel.farm_cases.store'), $this->caseForm($with));
    }

    private function question(array $with = []): FarmCase
    {
        $this->asFarmer();
        $this->send($with)->assertSessionHasNoErrors()->assertRedirect();

        return FarmCase::everywhere()->orderByDesc('number')->firstOrFail();
    }

    private function asExpert(User $expert): void
    {
        auth('web')->logout();
        $this->freshAccess();
        $this->actingAs($expert, 'admin')->withSession([AdminAccess::SIGNED_IN_AT => time(), AdminAccess::MFA_AT => time(), AdminAccess::LAST_SEEN => time()]);
    }

    private function speak(FarmCase $case, string $kind, string $body, array $with = []): TestResponse
    {
        return $this->post(route('admin.farm_cases.speak', $case), $with + ['kind' => $kind, 'body' => $body, 'form_key' => (string) Str::uuid()]);
    }

    public function test_a_question_is_asked_answered_with_an_entry_and_closed(): void
    {
        $entry = $this->publishedEntry();
        $expert = $this->expert();
        $cycle = $this->cycle();
        $this->get(route('panel.farm_cases.create'))->assertOk()->assertSee(__('farm_cases.what_is_seen'));
        $case = $this->question(['plant' => 'cycle:'.$cycle->id, 'photos' => [$this->picture(), $this->picture()], 'question' => 'পাতায় দাগ, আমার নম্বর ০১৭১১-২২৩৩৪৪']);

        $this->assertSame('FQ-000001', $case->number);
        $this->assertSame(FarmCase::SENT, $case->state);
        $this->assertSame([5, 40, 33.0, 'dhaka', 'সাভার'], [$case->began_days, $case->crop_days, (float) $case->area_dec, $case->district, $case->upazila]);
        $this->assertTrue($case->due_at->equalTo($case->sent_at->copy()->addHours(48)));
        $this->assertSame(1, $this->heard($expert, 'farm_case.for_expert'));
        $this->assertStringNotContainsString('২২৩৩৪৪', (string) DB::table('farm_case_messages')->value('body'));

        $this->asExpert($expert);
        $this->get(route('admin.farm_cases.index'))->assertOk()->assertSee($case->number)->assertSee('সাভার, ঢাকা');
        $this->speak($case, 'answer', 'আগে নিতে হবে')->assertSessionHas('error', __('farm_cases.errors.not_yours'));
        $this->post(route('admin.farm_cases.take', $case))->assertRedirect(route('admin.farm_cases.show', $case));
        $page = $this->get(route('admin.farm_cases.show', $case))->assertOk()->assertSee($entry->name_bn);
        $page->assertDontSee($this->farmer->name)->assertDontSee((string) $this->farmer->mobile)->assertDontSee(substr((string) $this->farmer->mobile, -8));

        // A dose in words is refused, out of the entry it goes.
        $this->speak($case, 'answer', 'প্রতি লিটার পানিতে ২ মিলি দিন')->assertSessionHasErrors('body');
        $this->speak($case, 'answer', 'এটা দাগ রোগ মনে হচ্ছে, নিচের তথ্য দেখুন।', ['entries' => [$entry->key], 'see_somebody' => '1'])->assertSessionHasNoErrors();
        $this->assertSame(FarmCase::ANSWERED, $case->refresh()->state);
        $this->assertNull($case->due_at);

        $this->asFarmer();
        $this->assertSame(1, $this->heard($this->farmer, 'farm_case.answer'));
        $this->get(route('panel.farm_cases.show', $case))->assertOk()->assertSee('এটা দাগ রোগ মনে হচ্ছে')->assertSee('Testazole')->assertSee(__('farm_cases.see_somebody'))->assertDontSee($expert->name);
        $this->post(route('panel.farm_cases.close', $case), ['helped' => 'maybe'])->assertSessionHasErrors('helped');
        $this->post(route('panel.farm_cases.close', $case), ['helped' => 'partly'])->assertSessionHasNoErrors();
        $this->assertSame([FarmCase::CLOSED, 'partly', 'farmer'], [$case->refresh()->state, $case->helped, $case->closed_by]);
        $this->post(route('panel.farm_cases.outcome', $case), ['outcome' => 'গাছ ভালো আছে']);
        $this->post(route('panel.farm_cases.outcome', $case), ['outcome' => 'অন্য কথা'])->assertSessionHasErrors('outcome');
        $this->assertSame('গাছ ভালো আছে', $case->refresh()->outcome);

        // Taken down later: the farmer does not see its dose any more.
        Entries::withdraw($entry->refresh(), 'ভুল পাওয়া গেছে', $this->checker);
        $this->get(route('panel.farm_cases.show', $case))->assertOk()->assertDontSee('Testazole')->assertSee(__('farm_cases.entry_gone'));
    }

    public function test_questions_wait_until_somebody_holds_the_role_and_the_switch_is_on(): void
    {
        $this->get(route('panel.farm_cases.index'))->assertOk()->assertSee(__('farm_cases.errors.closed_now'));
        $this->get(route('panel.farm_cases.create'))->assertOk()->assertSee('উপজেলা কৃষি অফিস')->assertDontSee('name="question"', false);
        $this->send()->assertSessionHasErrors('body');

        // A super admin may answer but does not hold the role.
        $super = $this->signInAdmin();
        $this->asExpert($super);
        $rules = array_map(strval(...), array_diff_key(CaseSettings::all(), ['open' => 1]));
        CaseSettings::fake(null);
        $this->assertSame(0, CaseSettings::get('open'), 'off at the start');
        $this->put(route('admin.farm_cases.settings.save'), $rules + ['open' => '1'])->assertSessionHasErrors('open');
        $expert = $this->signInAdmin(['agronomist']);
        $this->assertFalse(Cases::taking());
        $this->asExpert($super);
        $this->put(route('admin.farm_cases.settings.save'), ['open' => '1', 'open_max' => '২'] + $rules)->assertSessionHasNoErrors()->assertRedirect();
        $this->assertSame([1, 2], [CaseSettings::get('open'), CaseSettings::get('open_max')]);
        $this->assertTrue(Cases::taking());

        // The expert reads the rules and cannot change them.
        $this->asExpert($expert);
        $this->get(route('admin.farm_cases.settings'))->assertOk();
        $this->put(route('admin.farm_cases.settings.save'), $rules)->assertForbidden();
        DB::table('platform_admins')->where('user_id', $expert->id)->update(['status' => 'inactive']);
        $this->assertSame('closed_now', Cases::closedReason());
    }

    public function test_limits_and_the_same_form_twice(): void
    {
        $this->expert();
        CaseSettings::fake(['open' => 1, 'open_max' => 2, 'per_month' => 3]);
        $form = $this->caseForm(['photos' => [$this->picture()]]);
        $this->post(route('panel.farm_cases.store'), $form)->assertSessionHasNoErrors();
        $this->post(route('panel.farm_cases.store'), ['photos' => [$this->picture()]] + $form)->assertSessionHasNoErrors();
        $this->assertSame([1, 1], [FarmCase::everywhere()->count(), $this->keptFiles('farm_cases')]);

        $second = $this->question();
        $this->send(['photos' => [$this->picture()]])->assertSessionHasErrors('body');
        $this->assertSame(1, $this->keptFiles('farm_cases'));
        $this->post(route('panel.farm_cases.withdraw', $second))->assertSessionHasNoErrors();
        $this->question();
        FarmCase::everywhere()->update(['state' => FarmCase::CLOSED, 'closed_at' => now()]);
        $this->send()->assertSessionHasErrors('body');
        $this->travelTo(now()->addMonthNoOverflow()->startOfMonth()->addDays(2));
        $this->question();
        $this->send(['photos' => array_map(fn () => $this->picture(), range(1, 6))])->assertSessionHasErrors('photos');
        $this->send(['question' => 'দাগ'])->assertSessionHasErrors('question');
    }

    public function test_a_look_goes_with_its_pictures_which_stay_when_it_is_deleted(): void
    {
        $this->expert();
        $look = PlantLooks::start($this->farm, $this->farmer, ['crop_id' => (string) $this->crop()->getKey(), 'operation_id' => null, 'plant_part' => 'stem', 'began_days' => 4, 'words' => 'কাণ্ড নরম হয়ে গেছে', 'form_key' => (string) Str::uuid()], [$this->picture(), $this->picture()], false);
        $this->get(route('panel.farm_cases.create', ['photo' => $look->id]))->assertOk()->assertSee('কাণ্ড নরম হয়ে গেছে')->assertSee($look->id);
        $this->send(['crop_photo_id' => $look->id, 'photos' => array_map(fn () => $this->picture(), range(1, 4))])->assertSessionHasErrors('photos');
        $case = $this->question(['crop_photo_id' => $look->id, 'photos' => [$this->picture()]]);
        $this->assertSame(3, $case->photos()->count());
        PlantLooks::delete($look);
        $this->assertNull($case->refresh()->crop_photo_id);
        $this->get(route('panel.farm_cases.photo', [$case, $case->photos()->first()]))->assertOk();
        $this->assertSame([0, 3], [$this->keptFiles('crop_photos'), $this->keptFiles('farm_cases')]);

        // A look of another business cannot be sent.
        $foreign = new CropPhoto;
        $foreign->forceFill(['business_id' => $this->otherFarm()->getKey(), 'crop_id' => $this->crop()->getKey(), 'plant_part' => 'leaf', 'form_key' => (string) Str::uuid()])->save();
        $this->asFarmer();
        $this->send(['crop_photo_id' => $foreign->id])->assertSessionHasErrors('crop_photo_id');
    }

    private function otherFarm(): Business
    {
        $other = $this->signInOwner('farm');
        $this->adviceOn($other['business']);

        return $other['business'];
    }

    public function test_one_expert_at_a_time_asks_back_hands_over_and_notes_stay_among_them(): void
    {
        $first = $this->expert();
        $second = $this->expert();
        $case = $this->question();
        $this->asExpert($first);
        $this->post(route('admin.farm_cases.take', $case));
        $this->asExpert($second);
        $this->post(route('admin.farm_cases.take', $case))->assertSessionHas('error', __('farm_cases.errors.taken'));
        $this->speak($case, 'note', 'আমি আগে এমন দেখেছি, ২ মিলি লাগে')->assertSessionHasNoErrors();
        $this->speak($case, 'ask_back', 'কত গাছে?')->assertSessionHas('error');

        $this->asExpert($first);
        $this->post(route('admin.farm_cases.hand', $case), ['to' => (string) $first->id])->assertSessionHasErrors('to');
        $this->post(route('admin.farm_cases.hand', $case), ['to' => (string) $second->id, 'note' => 'আপনি দেখুন'])->assertSessionHasNoErrors();
        $this->assertSame((string) $second->id, (string) $case->refresh()->expert_id);
        $this->asExpert($second);
        $this->speak($case, 'ask_back', 'কত গাছে হয়েছে?')->assertSessionHasNoErrors();
        $this->assertSame(FarmCase::ASKED_BACK, $case->refresh()->state);
        $this->post(route('admin.farm_cases.hand', $case), ['to' => 'queue'])->assertSessionHasErrors('to');

        $this->asFarmer();
        $page = $this->get(route('panel.farm_cases.show', $case))->assertOk()->assertSee('কত গাছে হয়েছে?')->assertDontSee('আমি আগে এমন দেখেছি')->assertDontSee('আপনি দেখুন');
        $page->assertDontSee(__('farm_cases.kinds.note'));
        $this->post(route('panel.farm_cases.reply', $case), [])->assertSessionHasErrors('body');
        $key = (string) Str::uuid();
        foreach ([1, 2] as $ignored) {
            $this->post(route('panel.farm_cases.reply', $case), ['body' => 'দশটা গাছে', 'photos' => [$this->picture()], 'form_key' => $key])->assertSessionHasNoErrors();
        }
        $this->assertSame([FarmCase::TAKEN, 1, 1], [$case->refresh()->state, FarmCaseMessage::query()->where('kind', 'reply')->count(), $this->keptFiles('farm_cases')]);
        $this->assertNotNull($case->due_at);
        $this->assertSame(3, $this->heard($second, 'farm_case.for_expert'), 'sent, handed, replied');

        // Back to those that wait.
        $this->asExpert($second);
        $this->post(route('admin.farm_cases.hand', $case), ['to' => 'queue'])->assertSessionHasNoErrors();
        $this->assertSame([FarmCase::SENT, null], [$case->refresh()->state, $case->expert_id]);
    }

    public function test_nobody_answers_the_own_business(): void
    {
        $this->expert();
        $case = $this->question();
        $this->expectExceptionMessage('own');
        $this->expectException(CaseException::class);
        Cases::take($case, (string) $this->farmer->id);
    }

    public function test_who_may_see_what(): void
    {
        $this->expert();
        $case = $this->question(['photos' => [$this->picture()]]);
        $photo = FarmCasePhoto::query()->sole();
        $this->signInStaff($this->farm, 'viewer');
        $this->get(route('panel.farm_cases.show', $case))->assertOk()->assertDontSee(route('panel.farm_cases.withdraw', $case), false);
        $this->get(route('panel.farm_cases.photo', [$case, $photo]))->assertOk();
        $this->post(route('panel.farm_cases.withdraw', $case))->assertForbidden();

        $this->otherFarm();
        $this->get(route('panel.farm_cases.show', $case))->assertNotFound();
        $this->get(route('panel.farm_cases.photo', [$case, $photo]))->assertNotFound();
        $this->post(route('panel.farm_cases.reply', $case), ['body' => 'অন্যের'])->assertNotFound();
        $this->get(route('panel.farm_cases.index'))->assertOk()->assertDontSee($case->number);

        $this->signInAdmin(['finance']);
        $this->get(route('admin.farm_cases.index'))->assertForbidden();
        $this->get(route('admin.farm_cases.photo', [$case, $photo]))->assertForbidden();
        $this->signInAdmin(['agronomist']);
        $this->get(route('admin.farm_cases.photo', [$case, $photo]))->assertOk();
        $this->get(route('admin.farm_cases.photo', [Str::uuid(), $photo]))->assertNotFound();
    }

    public function test_the_queue_shows_late_ones_first_and_is_filtered(): void
    {
        $expert = $this->expert();
        $rice = $this->question();
        $potato = $this->question(['plant' => 'crop:'.$this->crop('potato')->getKey()]);
        $potato->forceFill(['due_at' => now()->subHour(), 'district' => 'bogura', 'upazila' => 'শিবগঞ্জ'])->save();
        $this->asExpert($expert);
        $this->get(route('admin.farm_cases.index'))->assertOk()->assertSeeInOrder([$potato->number, $rice->number])->assertSee(__('farm_cases.admin.late'));
        $this->get(route('admin.farm_cases.index', ['district' => 'bogura']))->assertSee($potato->number)->assertDontSee($rice->number);
        $this->get(route('admin.farm_cases.index', ['crop' => $rice->crop_id]))->assertSee($rice->number)->assertDontSee($potato->number);
        $this->get(route('admin.farm_cases.index', ['q' => '০০০০০২']))->assertSee($potato->number)->assertDontSee($rice->number);
        $this->get(route('admin.farm_cases.index', ['status' => 'mine']))->assertOk()->assertSee(__('farm_cases.admin.empty'));
    }

    public function test_what_happens_by_itself(): void
    {
        $expert = $this->expert();
        $case = $this->question(['photos' => [$this->picture()]]);
        $this->assertSame(0, array_sum(CaseJobs::run()));
        $this->travel(49)->hours();
        $this->assertSame(1, CaseJobs::run()['late']);
        $this->assertSame(0, CaseJobs::run()['late'], 'told once');
        $this->assertSame(2, $this->heard($expert, 'farm_case.for_expert'));

        // The expert is gone: somebody else can take it.
        Cases::take($case, (string) $expert->id);
        $next = $this->expert();
        DB::table('platform_admins')->where('user_id', $expert->id)->update(['status' => 'inactive']);
        $this->assertSame(1, CaseJobs::run()['freed']);
        Cases::take($case->refresh(), (string) $next->id);
        Cases::speak($case, (string) $next->id, 'answer', 'পাতা তুলে ফেলুন', [], [], false, null);

        $this->travel(31)->days();
        $this->assertSame(1, CaseJobs::run()['ended']);
        $this->assertSame([FarmCase::CLOSED, 'system', null], [$case->refresh()->state, $case->closed_by, $case->helped]);
        $this->asFarmer();
        $this->post(route('panel.farm_cases.close', $case), ['helped' => 'yes'])->assertSessionHasNoErrors();
        $this->travel(15)->days();
        $this->assertSame(1, CaseJobs::run()['asked']);
        $this->assertSame(0, CaseJobs::run()['asked'], 'asked once');
        $this->assertSame(3, $this->heard($this->farmer, 'farm_case.answer'), 'answered, ended, how is it now');

        $this->travel(12)->months();
        $this->assertSame(1, CaseJobs::run()['photos']);
        $this->assertSame([0, 0], [FarmCasePhoto::query()->count(), $this->keptFiles('farm_cases')]);
        $this->asFarmer();
        $this->get(route('panel.farm_cases.show', $case))->assertOk()->assertSee(__('farm_cases.photos_gone'));
    }

    public function test_the_copy_of_the_business_holds_no_notes_and_the_account_takes_them_along(): void
    {
        $expert = $this->expert();
        $case = $this->question(['photos' => [$this->picture()]]);
        Cases::take($case, (string) $expert->id);
        Cases::speak($case, (string) $expert->id, 'note', 'শুধু আমাদের জন্য', [], [], false, null);
        $sets = collect(ExportSets::business($this->farm)['sets'])->keyBy('key');
        $this->assertSame(1, $sets['farm_cases']['query']->count());
        $this->assertSame(['question'], $sets['farm_case_messages']['query']->pluck('kind')->all());
        $this->assertTrue($sets->has('crop_photos'));

        $this->farm->forceFill(['status' => 'closed'])->save();
        Cases::forget((string) $this->farmer->id);
        $this->assertSame([0, 0, 0], [FarmCase::everywhere()->count(), FarmCaseMessage::query()->count(), $this->keptFiles('farm_cases')]);
    }

    public function test_the_demo_questions_are_marked_and_hold_no_dose(): void
    {
        $this->farm->forceFill(['name' => 'রহিম খামার'])->save();
        foreach (['+8801711000009', '+8801711000010'] as $mobile) {
            User::factory()->create(['mobile' => $mobile]);
        }
        $this->seed([KnowledgeDemoSeeder::class, FarmCaseDemoSeeder::class, FarmCaseDemoSeeder::class]);
        $this->assertSame(2, FarmCase::everywhere()->count());
        foreach (FarmCaseMessage::query()->pluck('body') as $body) {
            $this->assertStringContainsString('নমুনা', $body);
            $this->assertFalse(CaseWords::hasDose($body));
        }
        $this->get(route('panel.farm_cases.show', FarmCase::everywhere()->where('number', 'FQ-000001')->sole()))->assertOk()->assertSee('(নমুনা)');
        // The next real one goes on from there.
        $this->expert();
        $this->assertSame('FQ-000003', $this->question()->number);
    }

    public function test_every_page_in_english_has_all_its_words(): void
    {
        $entry = $this->publishedEntry();
        $expert = $this->expert();
        $case = $this->question(['photos' => [$this->picture()]]);
        $this->asExpert($expert);
        $this->post(route('admin.farm_cases.take', $case));
        $look = fn (string $page) => $this->assertDoesNotMatchRegularExpression('/\b(crop_photos|farm_cases|farm_knowledge)\.[a-z_]+/',
            (string) preg_replace('/(href|src|action|name|for|id)="[^"]*"/', '', (string) $this->withSession(['locale' => 'en'])->get($page)->assertOk()->getContent()), $page);
        array_map($look, [route('admin.farm_cases.index', ['status' => 'mine']), route('admin.farm_cases.show', $case), route('admin.farm_cases.settings')]);
        $this->withSession(['locale' => 'bn']);
        $this->speak($case, 'answer', 'দেখুন', ['entries' => [$entry->key]]);
        $this->asFarmer();
        array_map($look, [route('panel.farm_cases.index'), route('panel.farm_cases.create'), route('panel.farm_cases.show', $case)]);
        $this->withSession(['locale' => 'en'])->get(route('panel.farm_cases.show', $case))->assertSee('Did the advice help?');
    }
}
