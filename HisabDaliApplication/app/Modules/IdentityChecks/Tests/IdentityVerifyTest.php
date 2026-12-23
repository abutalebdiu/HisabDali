<?php

namespace App\Modules\IdentityChecks\Tests;

use App\Models\Business;
use App\Models\User;
use App\Modules\AccountSecurity\Support\AccountDeletion;
use App\Modules\DataExports\Support\ExportSets;
use App\Modules\IdentityChecks\Models\IdentityCheck;
use App\Modules\IdentityChecks\Models\IdentityPaper;
use App\Modules\IdentityChecks\Support\Identity;
use App\Modules\IdentityChecks\Support\IdentityChecks;
use App\Modules\IdentityChecks\Support\IdentityException;
use App\Modules\IdentityChecks\Support\IdentityPapers;
use App\Modules\IdentityChecks\Support\IdentitySettings;
use Illuminate\Database\QueryException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Tests\TestCase;

/** M80.13 The person's side: sending with Bangla digits, what is refused, what is kept and when it goes, one NID one person, taking it back, a deleted account. Added by hand (batch 22). */
class IdentityVerifyTest extends TestCase
{
    use IdentityTestSetup;

    public function test_a_person_sends_nid_and_pictures_and_nothing_stands_open_anywhere(): void
    {
        $this->get(route('account.verify'))->assertRedirect(route('login'));
        $admin = $this->signInAdmin(['verification']);
        $user = $this->signIn($this->somebody(['name' => 'সোহেল']));
        $this->get(route('account.home'))->assertOk()->assertSee('যাচাইকৃত চিহ্ন')->assertSee(route('account.verify'));
        $this->get(route('account.verify'))->assertOk()->assertSee('আপনার NID আর ছবির কী হয়')->assertSee('৩০ দিন পরে মুছে যায়')->assertSee('NID হাতে আপনার মুখের ছবি');

        $this->post(route('account.verify.send'), $this->form())->assertSessionHasNoErrors()->assertRedirect(route('account.verify'))->assertSessionHas('status');
        $check = IdentityCheck::query()->sole();
        $this->assertSame(['waiting', 'IC-000001', 'মোঃ সোহেল রানা', '9987654321', '4321', '1995-04-10', 3, 3],
            [$check->state, $check->number, $check->name, $check->nid, $check->nid_last4, $check->birth_date, IdentityPaper::query()->count(), $this->pictureFiles()]);

        $written = $this->everythingWritten();
        foreach (['9987654321', '1995-04-10', 'মোঃ সোহেল রানা'] as $secret) {
            $this->assertStringNotContainsString($secret, $written);
        }

        foreach (IdentityPapers::disk()->allFiles('platform/identity') as $file) {
            $this->assertStringNotContainsString('JFIF', (string) IdentityPapers::disk()->get($file));
        }

        $this->assertSame([1, 0], [$this->heard($admin, 'identity.for_support'), $this->heard($user, 'identity.for_person')]);
        $this->get(route('account.verify'))->assertOk()->assertHeader('Cache-Control')->assertSee('৪৩২১')->assertSee('IC-000001')->assertDontSee('9987654321')->assertDontSee('৯৯৮৭৬৫৪৩২১')->assertDontSee('identity_form', false);
        // One open check: a second is not taken.
        $this->post(route('account.verify.send'), $this->form())->assertSessionHasErrors('identity');
        $this->assertSame([1, 3, false], [IdentityCheck::query()->count(), $this->pictureFiles(), Identity::isVerified((string) $user->id)]);
    }

    public function test_what_is_wrong_is_said_and_the_number_never_comes_back(): void
    {
        $this->signIn($this->somebody());
        $try = function (array $over) {
            // Past the limit of presses a minute.
            $this->travel(1)->minutes();

            return $this->from(route('account.verify'))->post(route('account.verify.send'), $this->form($over));
        };
        $try(['nid_no' => '১২৩৪৫'])->assertSessionHasErrors('nid_no');
        $this->assertArrayNotHasKey('nid_no', (array) session('_old_input'));
        $this->assertSame('মোঃ সোহেল রানা', session('_old_input')['name']);
        $try(['nid_no' => '99876a4321'])->assertSessionHasErrors('nid_no');
        // 17 figures begin with the year of birth.
        $try(['nid_no' => '19961234567890123'])->assertSessionHasErrors('nid_no');
        $try(['birth_date' => now('Asia/Dhaka')->subYears(18)->addDay()->toDateString()])->assertSessionHasErrors('birth_date');
        $try(['agree' => null])->assertSessionHasErrors('agree');
        $try(['name' => 'Sohel 123'])->assertSessionHasErrors('name');
        $papers = $this->papers();
        $try(['papers' => ['front' => $papers['front'], 'back' => $papers['back']]])->assertSessionHasErrors('papers.selfie');
        $try(['papers' => ['back' => $this->drawn(1)] + $papers])->assertSessionHasErrors('papers.back');
        $try(['papers' => ['selfie' => $this->drawn(3, 300, 200)] + $papers])->assertSessionHasErrors('papers.selfie');
        $this->assertArrayNotHasKey('nid_no', (array) session('_old_input'));
        $try(['papers' => ['front' => UploadedFile::fake()->createWithContent('a.jpg', 'no picture')] + $papers])->assertSessionHasErrors('papers.front');
        $this->assertSame([0, 0], [IdentityCheck::query()->count(), $this->pictureFiles()]);

        $this->signIn($this->somebody(['mobile_verified_at' => null]));
        $this->get(route('account.verify'))->assertOk()->assertSee(route('mobile.prove'))->assertDontSee('identity_form', false);
        $this->post(route('account.verify.send'), $this->form())->assertRedirect(route('mobile.prove'));
        $this->assertSame(0, IdentityCheck::query()->count());
    }

    public function test_only_so_many_tries_in_a_month_and_the_switch(): void
    {
        IdentitySettings::fake(['tries' => 2]);
        $user = $this->signIn($this->somebody());
        $this->waiting($user);
        $this->delete(route('account.verify.take_back'))->assertSessionHas('status');
        $this->travel(10)->days();
        $this->waiting($user);
        IdentityChecks::takeBack($user);
        $this->get(route('account.verify'))->assertOk()->assertSee('২বারের বেশি')->assertDontSee('identity_form', false);
        $this->post(route('account.verify.send'), $this->form())->assertSessionHasErrors('identity');
        // The first is out of the 30 days, the second not yet.
        $this->travel(21)->days();
        $this->post(route('account.verify.send'), $this->form())->assertSessionHasNoErrors();
        $this->assertSame(3, IdentityCheck::query()->count());

        IdentitySettings::fake(['open' => 0]);
        $other = $this->signIn($this->somebody());
        $this->get(route('account.home'))->assertOk()->assertDontSee(route('account.verify'));
        $this->get(route('account.verify'))->assertOk()->assertSee('এখন নতুন করে যাচাই নেওয়া হচ্ছে না');
        $this->post(route('account.verify.send'), $this->form(['nid_no' => '5556667778']))->assertSessionHasErrors('identity');
        $this->assertNull(IdentityChecks::open($other));
    }

    public function test_one_nid_is_one_person_also_with_the_year_in_front(): void
    {
        $first = $this->somebody(['name' => 'প্রথম জন']);
        $this->verified($first, '1234567890123');
        $admin = $this->signInAdmin(['verification']);
        $second = $this->signIn($this->somebody(['name' => 'দ্বিতীয় জন']));
        $this->post(route('account.verify.send'), $this->form(['nid_no' => '১৯৯৫১২৩৪৫৬৭৮৯০১২৩']))->assertRedirect(route('account.verify'));
        $check = IdentityChecks::latest($second);
        $this->assertSame(['refused', 'nid_used', null, 0], [$check->state, $check->reason, $check->birth_date, $check->papers()->count()]);
        $this->get(route('account.verify'))->assertOk()->assertSee('আগের অ্যাকাউন্টে ঢুকুন')->assertSee(route('site.contact'))->assertDontSee('প্রথম জন');
        $this->assertSame([1, false, true], [$this->heard($admin, 'identity.for_support'), Identity::isVerified((string) $second->id), Identity::isVerified((string) $first->id)]);
        $this->signInAdmin(['verification']);
        $this->get(route('admin.identity_checks.index', ['status' => 'nid_used']))->assertOk()->assertSee('দ্বিতীয় জন');
        $this->get(route('admin.identity_checks.show', $check))->assertOk()->assertSee('প্রথম জন')->assertSee('একই NID আরও যেখানে আছে');

        // Two who wait with the same number: the first mark wins, the other cannot get one.
        [$a, $b] = [$this->waiting($this->somebody(), '7776665554'), $this->waiting($this->somebody(), '7776665554')];
        $by = (string) User::factory()->create()->id;
        IdentityChecks::verify($a, '7776665554', $by);
        try {
            IdentityChecks::verify($b, '7776665554', $by);
            $this->fail();
        } catch (IdentityException $e) {
            $this->assertSame('nid_used_admin', $e->key);
        }
        $this->assertSame('waiting', $b->refresh()->state);
        // Once the mark is over, the number is free again.
        IdentityChecks::end($a->refresh(), 'sold', null, $by);
        $this->assertSame('verified', IdentityChecks::verify($b, '7776665554', $by)->state);
    }

    public function test_the_database_itself_keeps_one_open_check_and_one_mark_for_a_number(): void
    {
        $user = $this->somebody();
        $check = $this->waiting($user);
        $row = fn (array $over) => fn () => DB::transaction(fn () => DB::table('identity_checks')->insert($over + ['id' => (string) Str::uuid7(), 'number' => 'IC-9'.mt_rand(10000, 99999), 'user_id' => $user->id, 'state' => 'waiting', 'sent_at' => now()]));
        foreach ([$row([]), $row(['state' => 'wrong'])] as $insert) {
            try {
                $insert();
                $this->fail();
            } catch (QueryException) {
                $this->addToAssertionCount(1);
            }
        }
        $row(['state' => 'refused'])();
        $this->assertSame(2, IdentityCheck::query()->where('user_id', $check->user_id)->count());
    }

    public function test_pictures_go_after_their_days_and_the_number_only_with_the_mark(): void
    {
        $user = $this->somebody();
        $check = $this->verified($user);
        $this->assertSame(now('Asia/Dhaka')->addDays(30)->toDateString(), $check->purge_on->toDateString());
        $this->travel(29)->days();
        $this->assertSame([0, 3], [IdentityChecks::run(), $this->pictureFiles()]);
        $this->travel(1)->days();
        $this->assertSame([1, 0, 0], [IdentityChecks::run(), $this->pictureFiles(), IdentityChecks::run()]);
        $check->refresh();
        $this->assertSame(['verified', '9987654321', 'মোঃ সোহেল রানা', null, null], [$check->state, $check->nid, $check->name, $check->birth_date, $check->purge_on]);
        $this->assertTrue(Identity::isVerified((string) $user->id));
        $this->signIn($user);
        $this->get(route('account.verify'))->assertOk()->assertSee('জন্ম তারিখ মুছে ফেলা হয়েছে');

        $refused = IdentityChecks::refuse($this->waiting($this->somebody(), '1112223334'), 'unreadable', null, (string) $this->somebody()->id);
        $this->travel(7)->days();
        $this->assertSame([1, 0], [IdentityChecks::run(), $this->pictureFiles()]);
        $row = (array) DB::table('identity_checks')->where('id', $refused->id)->first();
        $this->assertSame([null, null, null, null, null, null, null, 'refused', 'unreadable'], [$row['name_enc'], $row['nid_enc'], $row['nid_hash'], $row['nid_last4'], $row['nid_key'], $row['birth_date_enc'], $row['account_name'], $row['state'], $row['reason']]);
    }

    public function test_the_person_gives_the_mark_back_and_all_is_gone_at_once(): void
    {
        $user = $this->signIn($this->somebody());
        $this->verified($user);
        $this->get(route('account.verify'))->assertOk()->assertSee('আপনি যাচাইকৃত')->assertSee('চিহ্ন ফিরিয়ে দিন')->assertDontSee('হ্যাঁ, মুছে দিন');
        $this->get(route('account.verify', ['take_back' => 1]))->assertOk()->assertSee('হ্যাঁ, মুছে দিন');
        $this->delete(route('account.verify.take_back'))->assertRedirect(route('account.verify'))->assertSessionHas('status');
        $check = IdentityCheck::query()->sole();
        $this->assertSame(['ended', 'taken_back', null, null, 0, false], [$check->state, $check->reason, $check->nid, $check->name, $this->pictureFiles(), Identity::isVerified((string) $user->id)]);
        $this->delete(route('account.verify.take_back'))->assertSessionHasErrors('identity');
        $this->get(route('account.verify'))->assertOk()->assertSee('identity_form', false);
        // Nobody else's is touched: the address knows only the one who is signed in.
        $other = $this->somebody();
        $this->verified($other, '5554443332');
        $this->delete(route('account.verify.take_back'));
        $this->assertTrue(Identity::isVerified((string) $other->id));
    }

    public function test_a_deleted_account_and_the_copy_of_my_data(): void
    {
        $user = $this->somebody();
        $this->verified($user);
        $set = collect(ExportSets::personal($user))->firstWhere('key', 'identity_checks');
        $this->assertSame([1, []], [$set['query']->count(), array_values(array_intersect($set['columns'], ['name_enc', 'nid_enc', 'nid_hash', 'nid_key', 'birth_date_enc', 'decided_by', 'account_name']))]);
        $this->assertContains('nid_last4', $set['columns']);
        $request = AccountDeletion::request($user, 'web', null);
        $this->travel(31)->days();
        $this->assertTrue(AccountDeletion::complete((string) $request->id));
        $check = IdentityCheck::query()->sole();
        $this->assertSame(['ended', 'deleted', null, null, null, 0, false], [$check->state, $check->reason, $check->nid, $check->name, $check->account_name, $this->pictureFiles(), Identity::isVerified((string) $user->id)]);
    }

    public function test_the_questions_other_parts_ask(): void
    {
        $user = $this->somebody();
        $other = $this->somebody();
        $this->verified($user);
        $business = Business::query()->forceCreate(['owner_id' => $user->id, 'name' => 'রানা ইলেকট্রিক', 'type' => 'repair', 'district' => 'dhaka', 'upazila' => 'সাভার']);
        $not = Business::query()->forceCreate(['owner_id' => $other->id, 'name' => 'অন্য দোকান', 'type' => 'repair', 'district' => 'dhaka', 'upazila' => 'সাভার']);
        DB::enableQueryLog();
        $this->assertSame([(string) $user->id => true], Identity::verifiedAmong([$user->id, $other->id, null, '']));
        $this->assertSame([(string) $business->id => true], Identity::businessesVerified([$business->id, $not->id]));
        $this->assertCount(2, DB::getQueryLog());
        $this->assertSame([[], [], false, false], [Identity::verifiedAmong([]), Identity::businessesVerified([]), Identity::isVerified(null), Identity::isVerified('')]);
        $this->assertSame([true, false], [Identity::businessVerified($business), Identity::businessVerified($not)]);
        $this->assertSame([$user->name], User::query()->whereExists(Identity::verifiedQuery('users.id'))->pluck('name')->all());
    }

    public function test_the_migration_goes_down_and_up_again_with_rows(): void
    {
        $this->verified($this->somebody());
        $migration = require base_path('app/Modules/IdentityChecks/Database/Migrations/2026_12_27_102000_create_identity_checks_tables.php');
        $migration->down();
        $this->assertFalse(Schema::hasTable('identity_checks'));
        $migration->up();
        $this->assertSame('waiting', $this->waiting($this->somebody())->state);
    }

    public function test_the_page_in_english_has_every_word(): void
    {
        $user = $this->somebody(['locale' => 'en']);
        $see = function () use ($user) {
            $this->signIn($user);
            $this->withSession(['locale' => 'en']);
            $html = $this->get(route('account.verify'))->assertOk()->getContent();
            $this->assertDoesNotMatchRegularExpression('/\b(identity_checks|validation|ui)\.[a-z_]+/', strip_tags((string) preg_replace('/<script.*?<\/script>/s', '', $html)));

            return $html;
        };
        $this->assertStringContainsString('What happens to your NID and pictures', $see());
        $check = $this->waiting($user);
        $this->assertStringContainsString('We are looking at your papers', $see());
        IdentityChecks::refuse($check, 'differs', 'The year is another one', (string) $this->somebody()->id);
        $this->assertStringContainsString('Type everything exactly as it stands on the NID.', $see());
        $this->verified($user);
        $this->assertStringContainsString('You are verified', $see());
    }
}
