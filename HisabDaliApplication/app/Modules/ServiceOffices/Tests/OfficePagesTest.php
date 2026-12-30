<?php

namespace App\Modules\ServiceOffices\Tests;

use App\Modules\EduStudents\Tests\PageWalk;
use App\Modules\ServiceBookings\Support\BookingWords;
use App\Modules\ServiceCatalog\Support\Slots;
use App\Modules\ServiceJobs\Models\ServiceQuote;
use App\Modules\ServiceOffices\Database\Seeders\ServiceOfficeDemoSeeder;
use App\Modules\ServiceOffices\Models\OfficePayment;
use App\Modules\ServiceOffices\Models\ServiceOffice;
use App\Modules\ServiceOffices\Support\OfficeMonthly;
use App\Modules\ServiceOffices\Support\OfficePapers;
use App\Modules\ServiceOffices\Support\OfficePays;
use App\Modules\ServiceOffices\Support\OfficePeople;
use App\Modules\ServiceOffices\Support\Offices;
use App\Modules\ServiceProviders\Support\ProviderPictures;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Str;
use Tests\TestCase;

/** M81.16 Every page of an office in both languages, for each kind of person; the paper and the admin; own data. Added by hand (batch 48). */
class OfficePagesTest extends TestCase
{
    use OfficeTestSetup;
    use PageWalk;
    use RefreshDatabase;

    /** @return list<string> names of the test, left out of the look at the words */
    private function names(): array
    {
        // "সকাল ১১টা – ১টা" is written with a dash everywhere (Slots).
        $slots = collect(['bn', 'en'])->flatMap(fn ($l) => BookingWords::in($l, fn () => array_map(Slots::label(...), Slots::all())))->all();

        return [...$slots, 'আলো ট্রেডিং', 'গুলশান শাখা', 'কারখানা শাখা', 'রহমান সাহেব', 'সুমি আক্তার', 'হেড স্যার', 'কুল কেয়ার', 'ঠান্ডা ঘর', 'বাড়ি ১২, রোড ৩, দোতলা', 'বাড়ি ১২, রোড ৩, দোতলা', 'বাড়ি ৯, মেইন রোড', 'বাড়ি ৯, মেইন রোড', 'ঠান্ডা হয় না', 'ঠান্ডা হয় না', 'test-ac-wash', 'WO-', 'গ্যাস', 'টি', 'BIN', 'VAT', 'এই মাসে নয়', (string) $this->cool->business->name, (string) $this->cool->business->owner->name, 'বাংলা', 'English', 'account', 'OM-', 'SI-', 'সেবা ', 'Service '];
    }

    /** Something on every page: a request, a bill open and one paid, a price that waits, an offer. */
    private function fill(): void
    {
        $this->office->forceFill(['paper_state' => 'passed'])->save();
        $this->wanted($this->clerk, ['slot' => '18-20']);
        $this->done($this->begun());
        $this->done($this->begun(['slot' => '14-16'], $this->second));
        $this->quote($this->begun(['slot' => '16-18']), [['labour', 'গ্যাস', '1', 400]], ServiceQuote::SENT);
        OfficePays::take((string) $this->cool->business_id, $this->office, 'cash', 60000, null, (string) Str::uuid(), (string) $this->cool->business->owner_id);
        OfficeMonthly::offer((string) $this->cool->business_id, $this->office, 500000, 5, $this->cool->business->owner);
        OfficePeople::invite($this->boss, $this->office, $this->buyer->mobile, ['pay']);
    }

    public function test_every_page_of_an_office_in_both_languages(): void
    {
        $this->fill();

        foreach (['bn', 'en'] as $locale) {
            foreach ([$this->boss, $this->head, $this->clerk, $this->buyer] as $user) {
                $user->forceFill(['locale' => $locale])->save();
                $walk = $this->asBuyer($user)->walkPages([route('account.service_offices.index'), route('account.service_offices.create')], '#^/account/service_offices#', $locale, $this->names(), 60);
                $this->assertSame([], $walk['faults'], $locale.' '.$user->name);
                $this->assertGreaterThan($user->is($this->boss) ? 14 : 1, $walk['pages']);
            }

            $owner = $this->asProvider();
            $owner->forceFill(['locale' => $locale])->save();
            $walk = $this->walkPages([route('panel.service_offices.index'), route('panel.service_offices.show', $this->office), route('panel.service_offices.receipt', [$this->office, OfficePayment::query()->sole()])], '#^/panel/service_offices#', $locale, $this->names(), 3);
            $this->assertSame([[], 3], [$walk['faults'], $walk['pages']], $locale.' panel');
        }
    }

    public function test_odd_forms_end_in_words(): void
    {
        $this->fill();
        $this->asBuyer($this->boss);
        $this->assertSame([], $this->sendOddForms([route('account.service_offices.create'), route('account.service_offices.edit', $this->office), route('account.service_offices.places.create', $this->office), route('account.service_offices.people.index', $this->office), route('services.book', [$this->item->slug, 'for' => $this->gulshan->id])]));
        $this->asProvider();
        $this->assertSame([], $this->sendOddForms([route('panel.service_offices.show', $this->office)]));
    }

    public function test_the_booking_form_offers_the_places_and_stays_as_it_was_without_an_office(): void
    {
        $this->asBuyer()->get(route('services.book', $this->item->slug))->assertOk()->assertDontSee('নিজের জন্য')->assertSee('name="address"', false);
        $this->asBuyer($this->boss)->get(route('services.book', $this->item->slug))->assertOk()->assertSee('নিজের জন্য')->assertSee('কারখানা শাখা')->assertSee('name="address"', false);
        // Refused for another reason: back to the same place.
        $back = $this->ask(['provider' => 'nobody-here'])->assertSessionHasErrors('provider')->headers->get('Location');
        $this->assertStringContainsString('for='.$this->gulshan->id, (string) $back);
    }

    public function test_the_paper_goes_to_an_admin_and_nobody_else_sees_it(): void
    {
        $this->asBuyer($this->boss)->post(route('account.service_offices.paper.send', $this->office), ['paper' => UploadedFile::fake()->create('x.pdf', 10, 'application/pdf')])->assertSessionHasErrors('paper');
        $this->post(route('account.service_offices.paper.send', $this->office), ['paper' => UploadedFile::fake()->image('paper.jpg', 900, 900), 'registration_no' => 'TRAD/1234'])->assertSessionHasNoErrors();
        $this->office->refresh();
        $this->assertSame(['waiting', 'TRAD/1234'], [$this->office->paper_state, $this->office->registration_no]);
        $raw = (array) \Illuminate\Support\Facades\DB::table('service_offices')->where('id', $this->office->id)->first();
        $this->assertStringNotContainsString('TRAD', json_encode($raw));
        $this->assertStringStartsNotWith("\xFF\xD8", (string) ProviderPictures::disk()->get($this->office->paper_path));
        $this->get(route('account.service_offices.paper', $this->office))->assertOk()->assertHeader('Content-Type', 'image/jpeg');
        $this->asBuyer($this->clerk)->get(route('account.service_offices.paper', $this->office))->assertForbidden();
        $this->asBuyer()->get(route('account.service_offices.paper', $this->office))->assertNotFound();

        $this->signInAdmin(['support']);
        $this->get(route('admin.service_offices.index'))->assertOk()->assertSee('আলো ট্রেডিং');
        $this->get(route('admin.service_offices.show', $this->office))->assertOk()->assertDontSee('TRAD/1234')->assertDontSee('1755000001');
        $this->get(route('admin.service_offices.paper', $this->office))->assertForbidden();
        $this->post(route('admin.service_offices.decide', $this->office), ['decision' => 'pass'])->assertForbidden();

        $this->freshAccess();
        $checker = $this->signInAdmin(['verification']);
        $this->get(route('admin.service_offices.show', $this->office))->assertOk()->assertSee('TRAD/1234');
        $this->get(route('admin.service_offices.paper', $this->office))->assertOk();
        $this->post(route('admin.service_offices.decide', $this->office), ['decision' => 'refuse'])->assertSessionHasErrors('reason');
        $path = $this->office->paper_path;
        $this->post(route('admin.service_offices.decide', $this->office), ['decision' => 'refuse', 'reason' => 'unreadable'])->assertSessionHas('success');
        $this->assertSame(['refused', null, false], [$this->office->refresh()->paper_state, $this->office->paper_path, ProviderPictures::disk()->exists($path)]);
        OfficePapers::send($this->boss, $this->office, UploadedFile::fake()->image('paper.jpg', 900, 900), null);
        $this->post(route('admin.service_offices.decide', $this->office), ['decision' => 'pass'])->assertSessionHas('success');
        $this->assertTrue($this->office->refresh()->isChecked());
        $this->post(route('admin.service_offices.pause', $this->office), ['why' => 'কাগজ আবার দেখতে হবে'])->assertSessionHas('success');
        $this->assertSame('paused', $this->office->refresh()->state);
        $this->asBuyer($this->boss)->get(route('account.service_offices.show', $this->office))->assertOk()->assertSee('কাগজ আবার দেখতে হবে');
        $this->freshAccess();
        $this->actingAs($checker, 'admin')->post(route('admin.service_offices.resume', $this->office))->assertSessionHas('success');
        // Another number on it: somebody looks again.
        Offices::update($this->boss, $this->office, ['registration_no' => 'TRAD/9999']);
        $this->assertSame('waiting', $this->office->refresh()->paper_state);

        foreach (['bn', 'en'] as $locale) {
            $walk = $this->walkPages([route('admin.service_offices.index')], '#^/admin/service_offices#', $locale, [...$this->names(), 'TRAD', 'ঢাকা', 'সাভার'], 20);
            $this->assertSame([], $walk['faults'], $locale);
        }
    }

    public function test_nobody_checks_the_paper_of_an_own_office(): void
    {
        $this->office->forceFill(['paper_state' => 'waiting', 'paper_path' => 'x'])->save();
        $admin = $this->signInAdmin(['super']);
        $this->join($admin, ['ask']);
        $this->post(route('admin.service_offices.decide', $this->office), ['decision' => 'pass'])->assertSessionHas('error');
        $this->assertSame('waiting', $this->office->refresh()->paper_state);
    }

    public function test_the_demo_can_run_twice(): void
    {
        $this->somebody('নাদিয়া', '+8801911000701');
        $this->somebody('তানভীর', '+8801911000702');
        $this->seed(ServiceOfficeDemoSeeder::class);
        $this->seed(ServiceOfficeDemoSeeder::class);
        $this->assertSame(1, ServiceOffice::query()->where('name', 'like', '%নমুনা%')->count());
    }
}
