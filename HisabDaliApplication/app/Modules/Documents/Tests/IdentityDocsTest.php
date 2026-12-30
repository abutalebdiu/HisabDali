<?php

namespace App\Modules\Documents\Tests;

use App\Models\AuditLog;
use App\Models\Business;
use App\Models\Document;
use App\Models\Role;
use App\Modules\Documents\Support\DocumentStore;
use App\Modules\Documents\Support\IdentityDocs;
use App\Modules\HotelGuests\Models\HotelPaperGate;
use App\Modules\Parties\Models\Party;
use App\Modules\Reports\Support\ReportAccess;
use App\Support\Access\Permissions;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/** M34 Copies of identity papers among the common papers: known by type and words, not taken for guests, patients and pupils, seen only with a key of their own. Added by hand (batch 51). */
class IdentityDocsTest extends TestCase
{
    use RefreshDatabase;

    private Business $business;

    private function open(string $type): void
    {
        $this->withoutVite();
        Storage::fake('local');
        config(['hisabdali.documents.disk' => 'local']);
        $this->business = $this->signInOwner($type)['business'];
        $this->partsOn($this->business, 'M34');
    }

    private function party(string $name, string ...$roles): Party
    {
        $party = new Party(['name' => $name]);
        $party->forceFill(['business_id' => $this->business->getKey()])->save();
        foreach ($roles as $role) {
            $party->allRoles()->create(['role_key' => $role, 'business_id' => $this->business->getKey()]);
        }

        return $party->refresh();
    }

    /** @param array<string, mixed> $more */
    private function send(string $owner, string $title, string $file = 'scan.pdf', array $more = []): TestResponse
    {
        return $this->post(route('panel.documents.store'), $more + ['owner' => $owner, 'kind' => 'other', 'title' => $title, 'files' => [UploadedFile::fake()->createWithContent($file, '%PDF-1.4 '.uniqid())]]);
    }

    private function one(string $title): Document
    {
        return Document::withoutGlobalScope('business')->where('title', $title)->firstOrFail();
    }

    public function test_which_words_speak_of_an_identity_paper(): void
    {
        foreach (['NID', 'nid_front', 'NID-1', 'এনআইডি কার্ড', 'এন.আই.ডি', "জাতীয় পরিচয়পত্র", "জাতী\u{09DF} পরিচ\u{09DF} পত্র", 'National ID of Karim', 'পাসপোর্টের কপি', 'my passport', 'জন্ম নিবন্ধন সনদ', 'birth-certificate', 'visa 2026', 'ভিসা', 'national-id', 'National Identity card', 'voter_id 2'] as $yes) {
            $this->assertTrue(IdentityDocs::speaks($yes), $yes);
        }
        foreach (['ট্রেড লাইসেন্স', 'Unidentified', 'nidhi store', 'পাসপোর্ট সাইজ ছবি', 'passport size photo', 'Visa card bill', 'ভিসা কার্ডের বিল', 'advisable', 'International Ideal Traders bill', 'National Idea Bank', 'VISA debit card', null, ''] as $no) {
            $this->assertFalse(IdentityDocs::speaks($no), (string) $no);
        }
    }

    public function test_a_copy_of_an_nid_is_seen_by_the_owner_and_by_who_got_the_right(): void
    {
        $this->open('retail');
        $supplier = $this->party('রহিম ট্রেডার্স', 'supplier');
        $this->send('party:'.$supplier->getKey(), 'রহিমের NID কার্ড')->assertSessionHasNoErrors()->assertSessionHas('success', fn (string $m) => str_contains($m, 'পরিচয়ের কাগজ'));
        // The name of the file is enough.
        $this->send('party:'.$supplier->getKey(), 'সামনের পাতা', 'nid_front.pdf')->assertSessionHasNoErrors();
        $this->send('party:'.$supplier->getKey(), 'সরবরাহের চুক্তি')->assertSessionHasNoErrors();
        [$nid, $page] = [$this->one('রহিমের NID কার্ড'), $this->one('সামনের পাতা')];
        $this->assertTrue($nid->identity && $page->identity);
        $this->assertFalse($this->one('সরবরাহের চুক্তি')->identity);
        // The log does not say whose identity paper it is.
        $this->assertStringNotContainsString('রহিমের NID', (string) json_encode(AuditLog::query()->get()->toArray(), JSON_UNESCAPED_UNICODE));

        $this->get(route('panel.documents.index'))->assertOk()->assertSee('রহিমের NID কার্ড');
        $this->get(route('panel.documents.file', $nid))->assertOk();

        foreach (['manager', 'viewer'] as $role) {
            $this->assertNotContains(IdentityDocs::KEY, Permissions::templates()[$role]);
        }
        $user = $this->signInStaff($this->business, 'manager');
        $this->get(route('panel.documents.index'))->assertOk()->assertSee('সরবরাহের চুক্তি')->assertDontSee('রহিমের NID')->assertDontSee('সামনের পাতা');
        $this->get(route('panel.parties.show', $supplier))->assertOk()->assertSee('সরবরাহের চুক্তি')->assertDontSee('রহিমের NID');
        foreach (['show', 'file', 'edit', 'renew'] as $page) {
            $this->get(route('panel.documents.'.$page, $nid))->assertNotFound();
        }
        $this->delete(route('panel.documents.destroy', $nid))->assertNotFound();
        // He may add one; he is told that he will not see it.
        $this->send('party:'.$supplier->getKey(), 'করিমের বিদেশি পাসপোর্ট')->assertSessionHasNoErrors()->assertRedirect();
        $this->get(route('panel.home'));
        $this->get(route('panel.documents.index'))->assertDontSee('করিমের বিদেশি');

        $role = Role::query()->withoutGlobalScope('business')->where('business_id', $this->business->getKey())->where('key', 'manager')->firstOrFail();
        $role->syncPermissions([...Permissions::templates()['manager'], IdentityDocs::KEY]);
        $this->freshAccess();
        $this->get(route('panel.documents.index'))->assertOk()->assertSee('রহিমের NID কার্ড');
        $this->get(route('panel.documents.file', $nid))->assertOk();
        $this->assertTrue(ReportAccess::holds($this->business, $user, IdentityDocs::KEY));
    }

    public function test_reminders_and_the_list_of_last_days_leave_it_out_too(): void
    {
        $this->open('retail');
        $this->send('business:'.$this->business->getKey(), 'মালিকের পাসপোর্ট', more: ['expires_on' => now('Asia/Dhaka')->addDays(7)->toDateString()])->assertSessionHasNoErrors();
        $this->get(route('panel.documents.expiry'))->assertOk()->assertSee('মালিকের পাসপোর্ট');
        $manager = $this->signInStaff($this->business, 'manager');
        $this->get(route('panel.documents.expiry'))->assertOk()->assertDontSee('মালিকের পাসপোর্ট');
        \App\Modules\Documents\Support\ExpiryReminders::run();
        $told = DB::table('notifications')->get();
        $this->assertGreaterThan(0, $told->count());
        $this->assertSame(0, $told->where('user_id', $manager->getKey())->count());
    }

    public function test_a_hotel_takes_no_identity_paper_of_a_guest(): void
    {
        $this->open('hotel');
        $guest = $this->party('করিম সাহেব', 'customer');
        $supplier = $this->party('মাছের আড়ত', 'supplier');
        $business = 'business:'.$this->business->getKey();

        $this->send('party:'.$guest->getKey(), 'এনআইডি')->assertSessionHasErrors(['title' => __('documents.identity.refuse.guest')]);
        $this->send('party:'.$guest->getKey(), 'কাগজ', 'Passport karim.pdf')->assertSessionHasErrors('files');
        $this->send('party:'.$guest->getKey(), '', more: ['kind' => 'passport'])->assertSessionHasErrors();
        $this->send($business, 'অতিথি করিমের জাতীয় পরিচয়পত্র')->assertSessionHasErrors('title');
        $this->assertSame(0, Document::withoutGlobalScope('business')->count());

        // His other papers, the owner's own and those of a supplier can be kept.
        $this->send('party:'.$guest->getKey(), 'বুকিংয়ের চিঠি')->assertSessionHasNoErrors();
        $this->send($business, 'মালিকের এনআইডি')->assertSessionHasNoErrors();
        $this->send('party:'.$supplier->getKey(), 'আড়তদারের এনআইডি')->assertSessionHasNoErrors();
        // Nor by a new name afterwards.
        $letter = $this->one('বুকিংয়ের চিঠি');
        $this->put(route('panel.documents.update', $letter), ['kind' => 'other', 'title' => 'করিমের NID'])->assertSessionHasErrors('title');
        $this->assertFalse($letter->refresh()->identity);

        // With an opinion the picture goes to the page of the guest, where it is kept secret.
        (new HotelPaperGate)->forceFill(['lawyer' => 'নমুনা আইনজীবী', 'opinion_on' => '2026-12-20', 'words' => 'নমুনা মত', 'keep_days' => 30, 'pictures' => true])->save();
        $this->send('party:'.$guest->getKey(), 'এনআইডি')->assertSessionHasErrors(['title' => __('documents.identity.refuse.guest_page')]);
    }

    public function test_nor_a_chamber_of_a_patient_nor_a_school_of_a_pupil(): void
    {
        $this->open('doctor');
        $this->send('business:'.$this->business->getKey(), 'রোগী সালমার NID')->assertSessionHasErrors(['title' => __('documents.identity.refuse.patient')]);
        $this->send('party:'.$this->party('সালমা', 'customer')->getKey(), 'NID')->assertSessionHasErrors('title');

        $this->open('school');
        $this->send('party:'.$this->party('আবুল (অভিভাবক)', 'guardian')->getKey(), 'জন্ম নিবন্ধন')->assertSessionHasErrors(['title' => __('documents.identity.refuse.pupil')]);
        $this->assertSame(0, Document::withoutGlobalScope('business')->count());
    }

    public function test_the_paper_of_an_employee_opens_with_the_key_for_his_nid(): void
    {
        $this->open('retail');
        $this->partsOn($this->business, 'M79');
        $employee = \App\Modules\Hr\Support\Employees::create($this->business, ['name' => 'জামাল কর্মী', 'mobile' => null, 'joined_on' => now('Asia/Dhaka')->toDateString(), 'pay_kind' => 'monthly'], null, (string) auth()->id());
        $this->send('employee:'.$employee->getKey(), 'জামালের এনআইডি')->assertSessionHasNoErrors();
        $this->get(route('panel.home')); // the message of the form is told once
        $this->signInStaff($this->business, 'manager');
        $this->get(route('panel.employees.show', $employee))->assertOk()->assertDontSee('জামালের এনআইডি');
        $this->get(route('panel.documents.file', $this->one('জামালের এনআইডি')))->assertNotFound();
        Role::query()->withoutGlobalScope('business')->where('business_id', $this->business->getKey())->where('key', 'manager')->firstOrFail()->syncPermissions([...Permissions::templates()['manager'], 'hr.employee.nid']);
        $this->freshAccess();
        $this->get(route('panel.employees.show', $employee))->assertOk()->assertSee('জামালের এনআইডি');
        $this->get(route('panel.documents.file', $this->one('জামালের এনআইডি')))->assertOk();
    }

    public function test_the_papers_that_are_there_are_marked_once_and_the_words_exist_in_both_languages(): void
    {
        $this->open('retail');
        $this->send('business:'.$this->business->getKey(), 'পুরোনো এনআইডি');
        DB::table('documents')->update(['identity' => false]);
        $migration = require base_path('app/Modules/Documents/Database/Migrations/2027_01_26_104000_mark_copies_of_identity_papers.php');
        $migration->down();
        $migration->up();
        $this->assertTrue($this->one('পুরোনো এনআইডি')->identity);
        $this->assertNotNull(DocumentStore::disk());

        $this->assertSame(array_keys((array) __('documents.identity.refuse', [], 'bn')), array_keys((array) __('documents.identity.refuse', [], 'en')));
        $this->get(route('panel.documents.create', ['lang' => 'en']))->assertOk()->assertDontSee('documents.identity');
    }
}
