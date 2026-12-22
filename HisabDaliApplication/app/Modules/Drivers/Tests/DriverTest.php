<?php

namespace App\Modules\Drivers\Tests;

use App\Models\AuditLog;
use App\Models\Document;
use App\Modules\DataExports\Support\ExportSets;
use App\Modules\Documents\Support\ExpiryReminders;
use App\Modules\Drivers\Models\Driver;
use App\Modules\Drivers\Models\DriverGuarantor;
use App\Modules\Drivers\Models\DriverPaper;
use App\Modules\Drivers\Models\VehicleDuty;
use App\Modules\Drivers\Support\DriverException;
use App\Modules\Drivers\Support\Drivers;
use App\Modules\Drivers\Support\LicencePaper;
use App\Modules\Parties\Models\Party;
use App\Modules\Parties\Support\PartyRoles;
use App\Modules\Sellers\Support\SellerStores;
use App\Modules\Vehicles\Tests\VehicleTestSetup;
use App\Support\Access\Access;
use App\Support\Access\CurrentBusiness;
use App\Support\Security\SensitiveData;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** M37.02 Drivers: the party behind them, private numbers and pictures, who may look, guarantors, licence reminders, leaving and cleaning up. NID and licence numbers are invented. Added by hand (batch 21). */
class DriverTest extends TestCase
{
    use RefreshDatabase, VehicleTestSetup;

    private const NID = '1234567890';

    private const LICENCE = 'DK0099887CL0001';

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
        Storage::fake('local');
        $this->clockAt('2026-12-22 12:00');
    }

    private function fields(array $data = []): array
    {
        return array_replace(['name' => 'রহিম মিয়া', 'mobile' => '০১৭১১-২২৩৩৪৪', 'joined_on' => '2026-01-05'], $data);
    }

    /** A driver with everything private, through the page. */
    private function full(array $data = []): Driver
    {
        $this->post(route('panel.drivers.store'), $this->fields($data + [
            'nid' => '১২৩৪ ৫৬৭-৮৯০', 'licence' => 'dk 0099887 cl0001', 'licence_class' => 'three_wheeler', 'licence_pro' => '1', 'licence_ends_on' => '2027-01-10', 'father_name' => 'করিম মিয়া', 'address' => 'গোপন গলি ৭', 'birth_date' => '1990-05-04',
            'emergency_name' => 'সালমা', 'emergency_relation' => 'স্ত্রী', 'emergency_mobile' => '০১৮১১২২৩৩৪৪', 'agreed' => '1', 'photo' => $this->picture(), 'nid_front' => $this->picture(), 'licence_back' => $this->picture(),
            'guarantors' => [['name' => 'জামিন আলী', 'mobile' => '০১৯১১২২৩৩৪৪', 'relation' => 'চাচা', 'nid' => '৯৮৭৬৫৪৩২১০৯৮৭', 'paper' => $this->picture()], ['name' => '', 'mobile' => '']],
        ]))->assertSessionHasNoErrors()->assertRedirect();

        return Driver::query()->with(['party', 'papers', 'guarantors.party', 'guarantors.paper'])->latest('created_at')->firstOrFail();
    }

    public function test_a_driver_is_a_party_and_nothing_private_is_readable(): void
    {
        $this->owner();
        $this->get(route('panel.drivers.index'))->assertOk()->assertSee(__('drivers.none'));
        $this->get(route('panel.drivers.create'))->assertOk();
        foreach (['mobile' => '০১৭', 'nid' => '১২৩', 'licence' => 'অআই', 'birth_date' => '2010-01-01', 'joined_on' => '2026-12-23', 'licence_class' => 'x'] as $field => $bad) {
            $this->post(route('panel.drivers.store'), $this->fields([$field => $bad]))->assertSessionHasErrors($field);
        }
        $this->post(route('panel.drivers.store'), $this->fields(['guarantors' => [['name' => 'কেউ', 'mobile' => '']]]))->assertSessionHasErrors('guarantors.0.mobile');
        // An NID or a paper without the driver's yes is not kept, and no file is left behind.
        $this->from('/x')->post(route('panel.drivers.store'), $this->fields(['nid' => self::NID, 'nid_front' => $this->picture()]))->assertSessionHasErrors('agreed');
        $this->assertStringNotContainsString(self::NID, json_encode(session()->all()));
        $this->post(route('panel.drivers.store'), $this->fields(['nid' => self::NID, 'mobile' => 'x']))->assertSessionHasErrors('mobile');
        $this->assertStringNotContainsString(self::NID, json_encode(session()->all()));
        $this->assertSame([0, 0, []], [Driver::query()->count(), Party::query()->count(), Storage::disk('local')->allFiles()]);

        $driver = $this->full();
        $this->assertSame(['রহিম মিয়া', '+8801711223344', self::NID, '7890', self::LICENCE, '0001', '1990-05-04', 'গোপন গলি ৭', '+8801811223344', '2026-12-22'], [
            $driver->displayName(), $driver->party->mobile, $driver->nid, $driver->nid_last4, $driver->licence, $driver->licence_last4, $driver->birth_date, $driver->address, $driver->emergency_mobile, $driver->agreed_on->toDateString()]);
        $this->assertSame([['driver'], ['guarantor']], [$driver->party->roleKeys(), $driver->guarantors[0]->party->roleKeys()]);
        $this->assertEqualsCanonicalizing(['photo', 'nid_front', 'licence_back', 'guarantor_paper'], $driver->papers->pluck('kind')->all());

        $raw = json_encode([DB::table('drivers')->get(), DB::table('driver_guarantors')->get(), DB::table('driver_papers')->get(), DB::table('documents')->get(), AuditLog::query()->withoutGlobalScopes()->get()->toArray()], JSON_UNESCAPED_UNICODE);
        foreach ([self::NID, self::LICENCE, '9876543210987', '1811223344', '1990-05-04', 'গোপন গলি'] as $secret) {
            $this->assertStringNotContainsString($secret, $raw);
        }
        foreach ($driver->papers as $paper) {
            $file = (string) SellerStores::disk()->get($paper->file_path);
            $this->assertStringNotContainsString('JFIF', $file);
            $this->assertStringContainsString('JFIF', SensitiveData::decrypt($file));
        }
        $this->assertCount(4, SellerStores::disk()->allFiles());
    }

    public function test_only_the_kyc_right_sees_whole_numbers_and_papers_and_every_look_is_written_down(): void
    {
        [$user, $business] = $this->owner();
        $driver = $this->full();
        [$photo, $nid] = [$driver->papers->firstWhere('kind', 'photo'), $driver->papers->firstWhere('kind', 'nid_front')];
        $secrets = [self::NID, '১২৩৪৫৬৭৮৯০', self::LICENCE, 'DK০০৯৯৮৮৭CL০০০১', '9876543210987', '৯৮৭৬৫৪৩২১০৯৮৭'];
        $hidden = function () use ($driver, $secrets) {
            foreach (['panel.drivers.index', 'panel.drivers.show', 'panel.drivers.edit', 'panel.parties.show'] as $route) {
                $page = $this->get(route($route, $route === 'panel.parties.show' ? $driver->party : $driver));
                foreach ($secrets as $secret) {
                    $page->assertDontSee($secret);
                }
            }
        };

        // The owner: masked until a reason is given; the change form never has them.
        $hidden();
        $this->get(route('panel.drivers.show', $driver))->assertOk()->assertSee('••••৭৮৯০')->assertSee(route('panel.drivers.paper', [$driver, $nid]).'" target', false);
        $this->from('/x')->post(route('panel.drivers.kyc', $driver), ['kyc_reason' => ''])->assertSessionHasErrors('kyc_reason');
        $this->assertFalse(AuditLog::query()->where('event', 'transport.driver.kyc_viewed')->exists());
        $this->post(route('panel.drivers.kyc', $driver), ['kyc_reason' => 'থানায় দিতে হবে'])->assertOk()->assertSee('১২৩৪৫৬৭৮৯০')->assertSee('DK০০৯৯৮৮৭CL০০০১')->assertSee('৯৮৭৬৫৪৩২১০৯৮৭');
        $this->assertSame('থানায় দিতে হবে', AuditLog::query()->where('event', 'transport.driver.kyc_viewed')->sole()->meta['reason']);
        $this->get(route('panel.drivers.paper', [$driver, $nid]))->assertOk()->assertHeader('Content-Type', 'image/jpeg')->assertHeader('Cache-Control', 'max-age=0, no-store, private');
        $this->assertSame(['picture' => 'nid_front'], AuditLog::query()->where('event', 'transport.driver.paper_viewed')->sole()->meta);
        $this->get(route('panel.drivers.paper', [$driver, $photo]))->assertOk();
        $this->assertSame(1, AuditLog::query()->where('event', 'transport.driver.paper_viewed')->count(), 'the photo of the driver is no paper');

        // A manager may change drivers, but not look.
        $this->signInStaff($business, 'manager');
        $hidden();
        $this->get(route('panel.drivers.show', $driver))->assertOk()->assertSee(__('drivers.kept'))->assertDontSee(route('panel.drivers.paper', [$driver, $nid]).'" target', false)->assertDontSee(route('panel.drivers.kyc', $driver));
        $this->post(route('panel.drivers.kyc', $driver), ['kyc_reason' => 'দেখতে চাই'])->assertForbidden();
        $this->get(route('panel.drivers.paper', [$driver, $nid]))->assertForbidden();
        $this->get(route('panel.drivers.paper', [$driver, $driver->guarantors[0]->paper]))->assertForbidden();
        $this->get(route('panel.drivers.paper', [$driver, $photo]))->assertOk();
        $this->put(route('panel.drivers.update', $driver), $this->fields(['licence_ends_on' => '2027-01-10']))->assertSessionHasNoErrors();

        $this->signInStaff($business, 'data_entry');
        $this->get(route('panel.drivers.show', $driver))->assertOk()->assertDontSee('গোপন গলি ৭')->assertDontSee('০৪-০৫-১৯৯০');
        $this->get(route('panel.drivers.index'))->assertOk()->assertDontSee('+8801711223344')->assertDontSee('০১৭১১২২৩৩৪৪');
        foreach (['get' => ['panel.drivers.edit', 'panel.drivers.create'], 'put' => ['panel.drivers.update'], 'post' => ['panel.drivers.leave', 'panel.drivers.back', 'panel.drivers.kyc']] as $verb => $routes) {
            foreach ($routes as $route) {
                $this->{$verb}(route($route, $driver))->assertForbidden();
            }
        }
        $this->delete(route('panel.drivers.paper.remove', [$driver, $nid]))->assertForbidden();

        // Another business; a paper of another driver.
        $this->owner();
        foreach (['panel.drivers.show', 'panel.drivers.edit'] as $route) {
            $this->get(route($route, $driver))->assertNotFound();
        }
        $this->post(route('panel.drivers.kyc', $driver), ['kyc_reason' => 'দেখতে চাই'])->assertNotFound();
        $this->get(route('panel.drivers.paper', [$driver, $nid]))->assertNotFound();
        $mine = $this->driver(CurrentBusiness::get(), 'আমার চালক');
        $this->get(route('panel.drivers.paper', [$mine, $nid]))->assertNotFound();
        $this->asMember($user, $business);
        $second = $this->driver($business, 'আরেক চালক');
        $this->get(route('panel.drivers.paper', [$second, $nid]))->assertNotFound();
        $this->delete(route('panel.drivers.paper.remove', [$second, $nid]))->assertNotFound();
    }

    public function test_change_keeps_what_was_left_empty_and_removes_what_was_ticked(): void
    {
        [, $business] = $this->owner();
        $driver = $this->full();
        $guarantor = $driver->guarantors[0];
        $row = ['id' => $guarantor->id, 'name' => 'জামিন আলী', 'mobile' => '01911223344', 'relation' => 'মামা', 'nid' => ''];
        $logs = fn () => AuditLog::query()->where('event', 'transport.driver.updated')->count();
        $same = $this->fields(['licence_class' => 'three_wheeler', 'licence_pro' => '1', 'licence_ends_on' => '2027-01-10', 'father_name' => 'করিম মিয়া', 'address' => 'গোপন গলি ৭', 'birth_date' => '1990-05-04', 'emergency_name' => 'সালমা', 'emergency_relation' => 'স্ত্রী', 'emergency_mobile' => '01811223344']);

        $this->put(route('panel.drivers.update', $driver), $same + ['guarantors' => [array_replace($row, ['relation' => 'চাচা'])]])->assertSessionHasNoErrors()->assertRedirect(route('panel.drivers.show', $driver));
        $this->assertSame(0, $logs(), 'nothing changed, nothing is written');
        $this->put(route('panel.drivers.update', $driver), $same + ['guarantors' => [$row], 'nid_front' => $this->picture()])->assertSessionHasNoErrors();
        $fresh = $driver->fresh(['papers', 'guarantors']);
        $this->assertSame([self::NID, self::LICENCE, 'মামা', '9876543210987', 4, 1], [$fresh->nid, $fresh->licence, $fresh->guarantors[0]->relation, $fresh->guarantors[0]->nid, $fresh->papers->count(), $logs()]);
        $this->assertCount(4, SellerStores::disk()->allFiles(), 'the old picture is gone');

        $this->put(route('panel.drivers.update', $driver), $same + ['remove_nid' => '1', 'guarantors' => [$row + ['remove' => '1'], ['name' => 'নতুন জামিন', 'mobile' => '01911223355']]])->assertSessionHasNoErrors();
        $fresh = $driver->fresh(['papers', 'guarantors.party']);
        $this->assertSame([null, null, ['নতুন জামিন'], 3], [$fresh->nid, $fresh->nid_last4, $fresh->guarantors->map(fn ($g) => $g->party->name)->all(), $fresh->papers->count()]);
        foreach ($fresh->papers as $paper) {
            $this->delete(route('panel.drivers.paper.remove', [$driver, $paper]))->assertRedirect(route('panel.drivers.show', $driver));
        }
        $this->assertSame([], SellerStores::disk()->allFiles());
        // Nothing private is kept any more, so the next NID needs a new yes.
        $this->put(route('panel.drivers.update', $driver), $same)->assertSessionHasNoErrors();
        $this->assertNull($driver->fresh()->agreed_on);
        $this->put(route('panel.drivers.update', $driver), ['nid' => self::NID] + $same)->assertSessionHasErrors('agreed');
        $this->assertNull($driver->fresh()->nid);
        $this->assertSame(1, Driver::query()->count());
    }

    public function test_the_same_person_and_the_same_numbers_twice(): void
    {
        [, $business] = $this->owner();
        $party = Party::query()->create(['name' => 'Abdur Rahim', 'mobile' => '+8801711223344']);
        $party->roles()->create(['role_key' => 'customer']);
        $this->from('/panel/drivers/create')->followingRedirects()->post(route('panel.drivers.store'), $this->fields())->assertOk()->assertSee(__('drivers.same_person'));
        $this->assertSame(0, Driver::query()->count());
        $this->post(route('panel.drivers.store'), $this->fields(['same_person' => '1', 'nid' => self::NID, 'agreed' => '1', 'licence' => self::LICENCE]))->assertSessionHasNoErrors();
        $driver = Driver::query()->sole();
        $this->assertSame([(string) $party->id, ['customer', 'driver']], [(string) $driver->party_id, $party->fresh()->roleKeys()]);
        $this->post(route('panel.drivers.store'), $this->fields(['name' => 'Abdur Rahim']))->assertSessionHasErrors('mobile');
        $this->post(route('panel.drivers.store'), $this->fields(['name' => 'অন্যজন', 'mobile' => '01711000009', 'nid' => self::NID, 'agreed' => '1']))->assertSessionHasErrors('nid');
        $this->post(route('panel.drivers.store'), $this->fields(['name' => 'অন্যজন', 'mobile' => '01711000009', 'licence' => 'DK-0099887-CL0001']))->assertSessionHasNoErrors();
        $this->post(route('panel.drivers.store'), $this->fields(['name' => 'তৃতীয়', 'mobile' => '01711000010', 'licence' => 'dk0099887cl0001']))->assertSessionHasErrors('licence');
        // He cannot stand guarantee for himself; a mobile of somebody else is not renamed.
        foreach ([['name' => 'Abdur Rahim', 'mobile' => '01711223344', 'field' => 'guarantors.0.mobile'], ['name' => 'ভুল নাম', 'mobile' => '01711000009', 'field' => 'guarantors.0.name']] as $row) {
            $this->put(route('panel.drivers.update', $driver), $this->fields(['name' => 'Abdur Rahim', 'guarantors' => [Arr::except($row, 'field')]]))->assertSessionHasErrors($row['field']);
        }
        $this->put(route('panel.drivers.update', $driver), $this->fields(['name' => 'Abdur Rahim', 'mobile' => '01711000009']))->assertSessionHasErrors('mobile');
        // Two businesses may both know the same man.
        $this->owner();
        $this->post(route('panel.drivers.store'), $this->fields(['nid' => self::NID, 'agreed' => '1']))->assertSessionHasNoErrors();
        // The role stays while he is on the list.
        $other = Driver::query()->sole()->party;
        $other->roles()->create(['role_key' => 'customer']);
        $refusal = PartyRoles::closeRefusal($other->fresh(), 'driver');
        $this->assertStringContainsString(__('drivers.errors.list'), (string) $refusal?->getMessage());
    }

    public function test_the_last_day_of_the_licence_is_a_paper_that_reminds(): void
    {
        [, $business] = $this->owner();
        $driver = $this->full();
        $paper = Document::query()->where('kind', LicencePaper::KIND)->sole();
        $this->assertSame(['party', (string) $driver->party_id, '2027-01-10', '••••0001', '', (string) $paper->id], [$paper->documentable_type, (string) $paper->documentable_id, $paper->expires_on->toDateString(), $paper->number, $paper->file_path, (string) $driver->fresh()->licence_document_id]);
        $this->get(route('panel.documents.show', $paper))->assertOk()->assertSee(__('documents.no_file'))->assertDontSee(route('panel.documents.file', ['document' => $paper, 'download' => 1]));
        $this->get(route('panel.documents.file', $paper))->assertNotFound();
        $this->get(route('panel.parties.show', $driver->party))->assertOk()->assertDontSee(self::LICENCE);
        $this->get(route('panel.documents.index'))->assertOk();
        $this->get(route('panel.documents.expiry'))->assertOk()->assertSee('রহিম মিয়া');
        $this->assertSame(1, ExpiryReminders::run('2026-12-22')['papers']);
        $this->asMember($business->owner ?? \App\Models\User::query()->findOrFail($business->owner_id), $business);

        // A new day on the driver's page moves the paper; a renewal on the Documents page moves the driver.
        Drivers::change($driver, ['name' => 'রহিম মিয়া', 'mobile' => '+8801711223344', 'joined_on' => '2026-01-05', 'licence_ends_on' => '2028-02-01'], [], (string) $business->owner_id);
        $this->assertSame(['2028-02-01', 1], [$paper->fresh()->expires_on->toDateString(), Document::query()->where('kind', LicencePaper::KIND)->count()]);
        $this->put(route('panel.documents.update', $paper), ['kind' => LicencePaper::KIND, 'expires_on' => '2028-03-01'])->assertSessionHasNoErrors();
        $this->assertSame('2028-03-01', $driver->fresh()->licence_ends_on->toDateString());
        $this->post(route('panel.documents.renew_store', $paper), ['expires_on' => '2033-03-01', 'files' => [$this->picture()]])->assertSessionHasNoErrors();
        $new = Document::query()->whereNotNull('renews_id')->sole();
        $this->assertSame(['2033-03-01', (string) $new->id], [$driver->fresh()->licence_ends_on->toDateString(), (string) $driver->fresh()->licence_document_id]);
        Drivers::change($driver->fresh(), ['name' => 'রহিম মিয়া', 'mobile' => '+8801711223344', 'joined_on' => '2026-01-05', 'licence_ends_on' => null], [], (string) $business->owner_id);
        $this->assertSame([Document::ARCHIVED, null], [$new->fresh()->status, $driver->fresh()->licence_document_id]);
    }

    public function test_leaving_ends_duties_and_later_the_private_things_go(): void
    {
        [$user, $business] = $this->owner();
        $driver = $this->full();
        $vehicle = $this->vehicle($business);
        $this->duty($vehicle, $driver, 'day');
        $this->duty($vehicle, $driver, 'night', '2026-12-28');
        $this->post(route('panel.drivers.leave', $driver), ['day' => '2026-01-01', 'reason' => 'গ্রামে ফিরে গেছেন'])->assertSessionHasErrors('day');
        $this->post(route('panel.drivers.leave', $driver), ['day' => '2026-12-20'])->assertSessionHasErrors('reason');
        $this->post(route('panel.drivers.leave', $driver), ['day' => '২০২৬-১২-২০', 'reason' => 'গ্রামে ফিরে গেছেন'])->assertSessionHasNoErrors()->assertSessionHas('success');
        $this->assertSame([['2026-12-20', 'day']], VehicleDuty::query()->get()->map(fn ($d) => [$d->to_on->toDateString(), $d->shift])->all());
        $this->assertSame(['left', false], [$driver->fresh()->status, Document::query()->where('kind', LicencePaper::KIND)->sole()->expiry_watch]);
        $this->get(route('panel.drivers.show', $driver))->assertOk()->assertSee('গ্রামে ফিরে গেছেন')->assertSee(__('drivers.leave.back'));
        $this->get(route('panel.drivers.index'))->assertOk()->assertDontSee(route('panel.drivers.show', $driver));
        $this->get(route('panel.drivers.index', ['status' => 'left']))->assertOk()->assertSee(route('panel.drivers.show', $driver));
        $this->post(route('panel.drivers.leave', $driver), ['day' => '2026-12-20', 'reason' => 'আবার'])->assertSessionHasErrors('day');

        // Comes back, leaves for good; a year later the numbers and pictures go, the name stays.
        $this->post(route('panel.drivers.back', $driver))->assertSessionHas('success');
        $this->post(route('panel.drivers.back', $driver))->assertSessionHas('error');
        $this->assertTrue(Document::query()->where('kind', LicencePaper::KIND)->sole()->expiry_watch);
        Drivers::leave($driver, '2026-12-22', 'অন্য কাজ');
        $this->assertSame([0, 0], [Drivers::run('2027-12-22'), DriverPaper::query()->whereNull('id')->count()]);
        $this->assertNotNull($driver->fresh()->nid);
        CurrentBusiness::clear();
        $this->assertSame([1, 0], [Drivers::run('2027-12-23'), Drivers::run('2027-12-23')]);
        $this->asMember($user, $business);
        $row = $driver->fresh(['party', 'papers', 'guarantors']);
        $this->assertSame([null, null, null, null, null, null, 'রহিম মিয়া', 0, null], [$row->nid, $row->nid_last4, $row->licence_last4, $row->address, $row->birth_date, $row->emergency_mobile, $row->displayName(), $row->papers->count(), $row->guarantors[0]->nid_last4]);
        $this->assertSame([], SellerStores::disk()->allFiles());
        $this->get(route('panel.drivers.show', $driver))->assertOk();
    }

    public function test_who_owes_money_keeps_the_papers(): void
    {
        [, $business] = $this->owner();
        $driver = $this->full();
        Drivers::leave($driver, '2026-12-22', 'অন্য কাজ');
        if (Drivers::owes($driver) === null) {
            $this->markTestSkipped('the daily deposit is not there');
        }
        \App\Modules\Ledger\Support\Posting::post($business, '2026-12-22', ['1100' => ['debit' => 50000, 'party_id' => (string) $driver->party_id], '4090' => ['credit' => 50000]], ['type' => 'test', 'id' => uniqid()], memo: 'বাকি');
        $this->assertSame(50000, Drivers::owes($driver));
        $this->get(route('panel.drivers.show', $driver))->assertOk()->assertSee('৳৫০০');
        $this->assertSame(0, Drivers::run('2030-01-01'));
        $this->assertNotNull($driver->fresh()->nid);
    }

    public function test_the_copy_of_the_business_and_a_deleted_account(): void
    {
        [$user, $business] = $this->owner();
        $driver = $this->full();
        $sets = collect(ExportSets::business($business)['sets'])->keyBy('key');
        foreach (['vehicle_details', 'drivers', 'driver_guarantors', 'driver_papers', 'vehicle_duties'] as $key) {
            $this->assertTrue($sets->has($key), $key);
        }
        $this->assertSame(['file_path'], $sets['driver_papers']['drop']);
        $row = \App\Support\Security\SensitiveFields::forExport('drivers', (array) DB::table('drivers')->first() + ['nid' => self::NID, 'licence' => self::LICENCE]);
        $this->assertSame([], array_intersect(['nid', 'licence', 'nid_enc', 'nid_hash', 'licence_enc', 'licence_hash', 'address_enc', 'birth_date_enc'], array_keys($row)));

        Drivers::forget((string) $user->id);
        $this->assertNotNull($driver->fresh()->nid, 'the business is still open');
        $business->forceFill(['status' => 'closed'])->save();
        Drivers::forget((string) $user->id);
        $this->assertNull($driver->fresh()->nid);
        $this->assertSame([], SellerStores::disk()->allFiles());
    }

    public function test_a_failed_save_leaves_no_file(): void
    {
        [, $business] = $this->owner();
        $this->full();
        $before = SellerStores::disk()->allFiles();
        try {
            Drivers::create($business, ['name' => 'দ্বিতীয়', 'mobile' => null, 'joined_on' => '2026-01-01', 'nid' => self::NID, 'agreed' => true], ['nid_front' => $this->picture()], (string) $business->owner_id);
            $this->fail('the same NID');
        } catch (DriverException $e) {
            $this->assertSame('nid_used', $e->reason);
        }
        $this->assertSame($before, SellerStores::disk()->allFiles());
        $this->assertSame([1, 1], [DriverGuarantor::query()->count(), Driver::query()->count()]);
        // A text that calls itself a picture.
        $this->post(route('panel.drivers.store'), $this->fields(['mobile' => '01711000019', 'agreed' => '1', 'nid_front' => \Illuminate\Http\UploadedFile::fake()->createWithContent('a.jpg', 'hello')]))->assertSessionHasErrors('nid_front');
    }

    public function test_every_page_in_english_has_its_words(): void
    {
        [, $business] = $this->owner();
        $driver = $this->full();
        $duty = $this->duty($this->vehicle($business), $driver, 'day');
        app()->setLocale('en');
        foreach ([route('panel.drivers.index'), route('panel.drivers.index', ['status' => 'left']), route('panel.drivers.create'), route('panel.drivers.show', $driver), route('panel.drivers.edit', $driver),
            route('panel.vehicle_duties.index'), route('panel.vehicle_duties.list'), route('panel.vehicle_duties.create'), route('panel.vehicle_duties.show', $duty)] as $url) {
            $html = $this->withSession(['locale' => 'en'])->get($url)->assertOk()->getContent();
            $this->assertStringContainsString('lang="en"', $html, $url);
            $this->assertDoesNotMatchRegularExpression('/>\s*(vehicles|drivers|vehicle_duties|documents|ui|assets)\.[a-z_.]+\s*</', $html, $url);
        }
        foreach (['drivers', 'vehicle_duties'] as $file) {
            [$bn, $en] = array_map(fn ($l) => array_keys(Arr::dot(require base_path('app/Modules/Drivers/lang/'.$l.'/'.$file.'.php'))), ['bn', 'en']);
            $this->assertSame($bn, $en, $file);
        }
    }
}
