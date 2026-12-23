<?php

namespace App\Modules\SalonCustomers\Tests;

use App\Models\AuditLog;
use App\Modules\Appointments\Support\Visits;
use App\Modules\DataExports\Support\ExportSets;
use App\Modules\Parties\Models\Party;
use App\Modules\SalonBills\Support\Bills;
use App\Modules\SalonCustomers\Database\Seeders\SalonCustomerDemo;
use App\Modules\SalonCustomers\Models\SalonCustomer;
use App\Modules\SalonCustomers\Models\SalonCustomerNote;
use App\Modules\SalonCustomers\Support\Customers;
use App\Modules\SalonReminders\Support\ReminderSettings;
use App\Support\Access\CurrentBusiness;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/** M42.06 The customers of a salon, the page of one, notes, "take care", the yes to SMS, and who may see what. Added by hand (batch 26). */
class CustomerPagesTest extends TestCase
{
    use CustomerSetup;
    use RefreshDatabase;

    private function page(?Party $party = null): string
    {
        return route('panel.salon_customers.show', $party ?? $this->salma);
    }

    public function test_the_list_finds_sorts_and_shows_who_has_not_come(): void
    {
        $this->get(route('panel.salon_customers.index'))->assertOk()->assertSee(__('salon_customers.none_yet'));
        $this->billOn('2026-12-20', $this->salma, $this->haircut);
        $this->billOn('2026-09-01', $old = $this->salonCustomer('রিনা বেগম', '+8801711223399'), $this->facial, null, 100000);
        $this->billOn('2026-09-02', $this->salma, $this->haircut, null, 500000, 'reversed');
        $this->salonCustomer('শুধু পক্ষ');

        $all = $this->get(route('panel.salon_customers.index'))->assertOk()->assertSeeInOrder(['সালমা আক্তার', 'রিনা বেগম'])->assertDontSee('শুধু পক্ষ')->assertSee('২ দিন আগে')->assertSee('মোট বিল ৳২০০');
        $this->assertStringNotContainsString('8801711223344', $all->getContent());
        $this->get(route('panel.salon_customers.index', ['away' => '৬০']))->assertOk()->assertSee('রিনা বেগম')->assertDontSee('সালমা আক্তার');
        $this->get(route('panel.salon_customers.index', ['q' => '৩৩৯৯']))->assertOk()->assertSee('রিনা বেগম')->assertDontSee('সালমা আক্তার');
        $this->get(route('panel.salon_customers.index', ['sort' => 'paisa']))->assertOk()->assertSeeInOrder(['রিনা বেগম', 'সালমা আক্তার']);
        $this->assertNotNull($old);
    }

    public function test_the_page_shows_visits_bills_and_what_is_usual(): void
    {
        $this->billOn('2026-12-01', $this->salma, $this->haircut, $this->mitu);
        $this->billOn('2026-11-01', $this->salma, $this->haircut, $this->mitu);
        $this->booking('2026-12-24', '11:00');
        $gone = $this->booking('2026-12-23', '15:00');
        Visits::cancel($gone, 'customer');

        $this->get($this->page())->assertOk()->assertSee('২ বার এসেছেন')->assertSee('মোট বিল ৳৪০০')->assertSee('মিতু রানী করেছেন')->assertSee('বেশি নেন: চুল কাটা (২ বার)')
            ->assertSee(__('salon_customers.ahead'))->assertSee('২৪-১২-২০২৬')->assertSee('২৩-১২-২০২৬')->assertSee('tel:+8801711223344', false)->assertSee('service_id%5D='.$this->haircut->getKey(), false);
        // A real bill of today through the till.
        $done = $this->booking('2026-12-22', '13:00');
        Visits::done(Visits::start(Visits::came($done)));
        $this->get($this->page())->assertOk()->assertSee('৩ বার এসেছেন')->assertSee(__('salon_customers.no_bill'));
        $bill = Bills::create($this->salon, ['form_key' => (string) Str::uuid(), 'appointment_id' => $done->getKey(), 'services' => [['service_id' => $this->haircut->getKey(), 'staff_id' => $this->shirin->getKey()]], 'auto_pay' => true], (string) $this->salonOwner->getKey());
        $this->get($this->page())->assertOk()->assertSee('৩ বার এসেছেন')->assertDontSee(__('salon_customers.no_bill'))->assertSee($bill->number())->assertSee('মোট বিল ৳৬০০');
    }

    public function test_notes_and_what_is_usual(): void
    {
        $this->post(route('panel.salon_customers.notes.store', $this->salma), ['kind' => 'colour', 'body' => 'রঙ ৬.৩, ৩০ মিনিট'])->assertRedirect($this->page().'#notes');
        $this->post(route('panel.salon_customers.notes.store', $this->salma), ['kind' => 'gossip', 'body' => ''])->assertSessionHasErrors(['kind', 'body']);
        $this->put(route('panel.salon_customers.usual', $this->salma), ['usual_staff_id' => $this->mitu->getKey(), 'usual_service_id' => $this->facial->getKey()])->assertSessionHasNoErrors();
        $this->put(route('panel.salon_customers.usual', $this->salma), ['usual_staff_id' => (string) Str::uuid(), 'usual_service_id' => ''])->assertSessionHasErrors('usual_staff_id');

        $this->get($this->page())->assertOk()->assertSee('রঙ ৬.৩, ৩০ মিনিট')->assertSee('২২-১২-২০২৬, লিখেছেন '.$this->salonOwner->name);
        $row = Customers::of($this->salon, (string) $this->salma->getKey());
        $this->assertSame([$this->mitu->getKey(), $this->facial->getKey()], [$row->usual_staff_id, $row->usual_service_id]);
        // Somebody with a note is a customer of the list, though never here.
        $this->get(route('panel.salon_customers.index'))->assertOk()->assertSee('সালমা আক্তার')->assertSee(__('salon_customers.never'));

        $note = SalonCustomerNote::query()->sole();
        $rina = $this->salonCustomer('রিনা');
        $this->delete(route('panel.salon_customers.notes.destroy', [$rina, $note]))->assertNotFound();
        $this->delete(route('panel.salon_customers.notes.destroy', [$this->salma, $note]))->assertRedirect();
        $this->assertSame(0, SalonCustomerNote::query()->count());
    }

    public function test_take_care_needs_a_yes_is_encrypted_and_never_in_the_log_or_the_copy(): void
    {
        $words = 'ব্লিচে গলার চামড়া লাল হয়';
        $this->from($this->page())->put(route('panel.salon_customers.care', $this->salma), ['care_text' => $words])->assertSessionHasErrors('care_wanted');
        $this->assertStringNotContainsString($words, json_encode(session()->all(), JSON_UNESCAPED_UNICODE));
        $this->put(route('panel.salon_customers.care', $this->salma), ['care_text' => $words, 'care_wanted' => '1'])->assertSessionHasNoErrors();

        $raw = DB::table('salon_customers')->sole();
        $this->assertStringNotContainsString('ব্লিচ', (string) json_encode($raw, JSON_UNESCAPED_UNICODE));
        $this->assertSame($words, SalonCustomer::query()->sole()->care);
        $this->assertStringNotContainsString('ব্লিচ', AuditLog::query()->withoutGlobalScopes()->get()->toJson(JSON_UNESCAPED_UNICODE));
        $this->get($this->page())->assertOk()->assertSee($words);

        $this->asSalonStaff('viewer');
        $this->get($this->page())->assertOk()->assertDontSee($words)->assertDontSee('id="care"', false);
        $this->put(route('panel.salon_customers.care', $this->salma), ['care_text' => 'x', 'care_wanted' => '1'])->assertForbidden();
        $this->asSalonOwner();
        $this->delete(route('panel.salon_customers.care_drop', $this->salma))->assertRedirect();
        $this->assertNull(SalonCustomer::query()->sole()->care);
    }

    public function test_the_yes_to_sms_and_the_way_back(): void
    {
        $this->post(route('panel.salon_customers.sms', $this->salma), [])->assertSessionHasErrors('sms_how');
        $this->post(route('panel.salon_customers.sms', $this->salma), ['sms_how' => 'phone'])->assertSessionHasNoErrors();
        $this->get($this->page())->assertOk()->assertSee('২২-১২-২০২৬ রাজি হয়েছেন (ফোনে বলেছেন)');
        $this->delete(route('panel.salon_customers.sms_end', $this->salma))->assertRedirect();
        $this->assertFalse(SalonCustomer::query()->sole()->agreesToSms());
        $this->get($this->page())->assertOk()->assertSee('২২-১২-২০২৬ থেকে আর চান না।');

        $this->post(route('panel.salon_customers.sms', $none = $this->salonCustomer('নম্বর নেই')), ['sms_how' => 'spoken'])->assertSessionHasErrors('sms_how');
        $this->salma->forceFill(['sms_opt_out' => true])->save();
        $this->post(route('panel.salon_customers.sms', $this->salma), ['sms_how' => 'spoken'])->assertSessionHasErrors('sms_how');
        $this->assertNotNull($none);
    }

    public function test_all_notes_go_when_the_customer_asks(): void
    {
        Customers::note($this->salon, $this->salma, 'style', 'ছোট করে কাটা', null);
        Customers::care($this->salon, $this->salma, 'কিছু', true, null);
        Customers::usual($this->salon, $this->salma, (string) $this->mitu->getKey(), null);
        Customers::agree($this->salon, $this->salma, 'spoken', null);
        $this->delete(route('panel.salon_customers.forget', $this->salma))->assertRedirect();

        $row = SalonCustomer::query()->sole();
        $this->assertSame([0, null, null, true], [SalonCustomerNote::query()->count(), $row->care, $row->usual_staff_id, $row->agreesToSms()]);
    }

    public function test_another_salon_and_the_rights(): void
    {
        $this->billOn('2026-12-20', $this->salma, $this->haircut, null, 77700);
        Customers::note($this->salon, $this->salma, 'style', 'ছোট করে কাটা', null);
        // The person at the desk writes; who only looks sees no buttons; money only with the right to see bills.
        $this->asSalonStaff('data_entry');
        $this->get($this->page())->assertOk()->assertSee('৳৭৭৭')->assertSee(__('salon_customers.notes.add'));
        $this->asSalonStaff('viewer');
        $this->get($this->page())->assertOk()->assertDontSee(__('salon_customers.notes.add'));
        $this->post(route('panel.salon_customers.notes.store', $this->salma), ['kind' => 'other', 'body' => 'x'])->assertForbidden();

        ['business' => $other] = $this->signInOwner('salon');
        $this->withSession([CurrentBusiness::SESSION_KEY => $other->getKey()]);
        $this->get($this->page())->assertNotFound();
        $this->get(route('panel.salon_customers.index'))->assertOk()->assertDontSee('সালমা আক্তার');
        $this->post(route('panel.salon_customers.notes.store', $this->salma), ['kind' => 'other', 'body' => 'x'])->assertNotFound();
        // A shop has no salon.
        ['business' => $shop] = $this->signInOwner('retail');
        $this->withSession([CurrentBusiness::SESSION_KEY => $shop->getKey()])->get(route('panel.salon_customers.index'))->assertRedirect();
    }

    public function test_the_demo_rows_come_once_and_the_party_page_leads_here(): void
    {
        SalonCustomerDemo::fill($this->salon);
        SalonCustomerDemo::fill($this->salon);
        $this->assertSame([1, 1], [SalonCustomer::query()->count(), SalonCustomerNote::query()->count()]);
        $this->assertSame(0, ReminderSettings::of($this->salon->fresh())['sms']);
        $this->get(route('panel.parties.show', $this->salma))->assertOk()->assertSee($this->page(), false);
    }

    public function test_the_pages_in_english(): void
    {
        $this->billOn('2026-12-20', $this->salma, $this->haircut, $this->mitu);
        $this->booking('2026-12-24', '11:00');
        Customers::note($this->salon, $this->salma, 'style', 'Short', (string) $this->salonOwner->getKey());
        Customers::care($this->salon, $this->salma, 'Bleach', true, (string) $this->salonOwner->getKey());
        Customers::agree($this->salon, $this->salma, 'spoken', (string) $this->salonOwner->getKey());
        $this->salonOwner->forceFill(['locale' => 'en'])->save();

        foreach ([route('panel.salon_customers.index'), $this->page()] as $url) {
            $html = $this->withSession(['locale' => 'en'])->get($url)->assertOk()->getContent();
            $this->assertDoesNotMatchRegularExpression('/(salon_customers|salon_reminders|appointments|salon_services)\.[a-z_]+[.a-z_]*/', (string) preg_replace('/(href|action|src|content)="[^"]*"/', '', $html));
            $this->assertStringContainsString('20-12-2026', $html);
        }
    }

    public function test_the_copy_of_the_business_and_an_account_that_goes(): void
    {
        Customers::care($this->salon, $this->salma, 'ব্লিচ', true, null);
        Customers::note($this->salon, $this->salma, 'style', 'ছোট', null);
        $sets = collect(ExportSets::business($this->salon))->flatten(1)->filter(fn ($set) => is_array($set) && in_array($set['table'] ?? null, ['salon_customers', 'salon_customer_notes'], true))->keyBy('table');
        $this->assertCount(2, $sets);
        $this->assertStringNotContainsString('care_enc', json_encode(ExportSets::clean($sets['salon_customers'], (array) DB::table('salon_customers')->sole(), 'business')));

        Customers::forget((string) Str::uuid7());
        $this->assertSame(1, SalonCustomer::query()->count());
        Customers::forget((string) $this->salonOwner->getKey());
        $this->assertSame([0, 0], [SalonCustomer::query()->count(), SalonCustomerNote::query()->count()]);
    }
}
