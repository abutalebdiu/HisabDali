<?php

namespace App\Modules\ServiceOffices\Tests;

use App\Modules\DataExports\Support\ExportSets;
use App\Modules\ServiceBookings\Models\ServiceBooking;
use App\Modules\ServiceOffices\Models\OfficePerson;
use App\Modules\ServiceOffices\Support\OfficePapers;
use App\Modules\ServiceOffices\Support\OfficePeople;
use App\Modules\ServiceOffices\Support\OfficeRequests;
use App\Modules\ServiceOffices\Support\Offices;
use App\Modules\ServiceWarranty\Support\Claims;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/** M81.16 Holes found by the review of batch 48: free visits of an office, the mark and the name it was given for, and whose copy of the data holds what. Added by hand (batch 48). */
class OfficeGuardsTest extends TestCase
{
    use OfficeTestSetup;
    use RefreshDatabase;

    /** A free visit under the warranty of a job the clerk had booked for the office. */
    private function freeVisit(): ServiceBooking
    {
        Offices::update($this->boss, $this->office, ['approval_above_paisa' => 100000]);
        $b = $this->done($this->begun(user: $this->clerk))->booking;
        $claim = Claims::ask($this->clerk, $b->number, 'আবার পানি পড়ছে', [], (string) Str::uuid())->refresh();

        return Claims::accept((string) $b->business_id, (string) $claim->getKey(), $b->business->owner, now('Asia/Dhaka')->addDays(2)->toDateString(), '09-11')->refresh();
    }

    public function test_a_free_visit_stays_with_the_office_when_who_asked_is_taken_off(): void
    {
        $visit = $this->freeVisit();
        $this->assertSame([(string) $this->office->id, (string) $this->gulshan->id, (string) $this->clerk->id], [(string) $visit->service_office_id, (string) $visit->office_place_id, (string) $visit->office_asked_by]);
        $this->asBuyer($this->boss)->get(route('account.service_offices.bookings.show', [$this->office, $visit->number]))->assertOk();
        OfficePeople::remove($this->boss, $this->office, (string) OfficePerson::query()->where('user_id', $this->clerk->id)->sole()->getKey());
        $this->assertSame([(string) $this->boss->id, 'রহমান সাহেব'], [(string) $visit->refresh()->user_id, $visit->buyer_name]);
        $this->asBuyer($this->clerk)->get(route('services.booking', $visit->number))->assertNotFound();
        $this->get(route('account.bookings'))->assertOk()->assertDontSee($visit->number);
    }

    public function test_extra_work_on_a_free_visit_goes_by_the_limit_of_the_office(): void
    {
        $visit = $this->freeVisit();
        $quote = (new \App\Modules\ServiceJobs\Models\ServiceQuote)->forceFill(['state' => 'sent', 'total_paisa' => 500000]);
        $quote->setRelation('lines', collect([(new \App\Modules\ServiceJobs\Models\ServiceQuoteLine)->forceFill(['kind' => 'labour', 'amount_paisa' => 500000, 'unit_paisa' => 500000, 'qty' => 1, 'name' => 'কাজ'])]));
        $this->assertFalse(OfficeRequests::mayQuote($visit, $quote, $this->clerk));
        $this->assertTrue(OfficeRequests::mayQuote($visit, $quote, $this->boss));
    }

    public function test_the_mark_belongs_to_the_name_on_the_paper(): void
    {
        OfficePapers::send($this->boss, $this->office, UploadedFile::fake()->image('paper.jpg', 900, 900), 'TRAD/1');
        $this->signInAdmin(['verification']);
        $this->post(route('admin.service_offices.decide', $this->office), ['decision' => 'pass'])->assertSessionHas('success');
        Offices::update($this->boss, $this->office, ['name' => 'আলো  ট্রেডিং', 'bin' => '000123456-0101']);
        $this->assertTrue($this->office->refresh()->isChecked());
        Offices::update($this->boss, $this->office, ['name' => 'আরেক কোম্পানি লিমিটেড']);
        $this->assertSame(['waiting', false], [$this->office->refresh()->paper_state, $this->office->isChecked()]);
        $this->asBuyer($this->boss)->get(route('account.service_offices.show', $this->office))->assertOk()->assertDontSee(__('service_offices.papers.passed'));
    }

    public function test_the_yes_is_to_the_paper_and_the_name_the_admin_looked_at(): void
    {
        OfficePapers::send($this->boss, $this->office, UploadedFile::fake()->image('paper.jpg', 900, 900), 'TRAD/1');
        $this->signInAdmin(['verification']);
        $seen = fn () => preg_match('/name="seen" value="([^"]+)"/', (string) $this->get(route('admin.service_offices.show', $this->office))->assertOk()->getContent(), $m) === 1 ? $m[1] : '';
        $old = $seen();
        // While the page stands open the office becomes somebody else.
        Offices::update($this->boss, $this->office, ['name' => 'আরেক কোম্পানি লিমিটেড']);
        $this->post(route('admin.service_offices.decide', $this->office), ['decision' => 'pass', 'seen' => $old])->assertSessionHas('error');
        $this->assertSame('waiting', $this->office->refresh()->paper_state);
        $this->post(route('admin.service_offices.decide', $this->office), ['decision' => 'pass', 'seen' => $seen()])->assertSessionHas('success');
        $this->assertTrue($this->office->refresh()->isChecked());
    }

    public function test_the_own_copy_holds_nothing_of_the_office_that_somebody_else_wrote(): void
    {
        $visit = $this->freeVisit();
        $own = $this->booking(['slot' => '14-16'], $this->boss);
        DB::table('service_contracts')->insert(['id' => $cid = (string) Str::uuid7(), 'number' => 'SC-261227-0001', 'user_id' => $this->clerk->id, 'business_id' => $visit->business_id, 'service_provider_id' => $visit->service_provider_id, 'provider_name' => 'x', 'service_item_id' => $visit->service_item_id,
            'service_name' => '{}', 'service_office_id' => $this->office->id, 'state' => 'active', 'terms' => '{}', 'units_count' => 1, 'unit_paisa' => 100, 'price_paisa' => 100, 'buyer_name' => 'আলো ট্রেডিং', 'district' => 'dhaka', 'upazila' => 'সাভার', 'address' => 'বাড়ি ১২, রোড ৩, দোতলা', 'wish_month' => '2027-01-01',
            'words' => 'সুমির নিজের কথা', 'starts_on' => '2027-01-01', 'ends_on' => '2027-12-31', 'form_key' => (string) Str::uuid(), 'created_at' => now(), 'updated_at' => now()]);
        OfficePeople::remove($this->boss, $this->office, (string) OfficePerson::query()->where('user_id', $this->clerk->id)->sole()->getKey());
        $this->assertSame((string) $this->boss->id, DB::table('service_contracts')->where('id', $cid)->value('user_id'));
        $sets = collect(ExportSets::personal($this->boss))->keyBy('key');
        $all = $sets->map(fn (array $s) => $s['query']->get()->toJson(JSON_UNESCAPED_UNICODE));

        foreach (['service_contracts', 'service_warranty_claims', 'service_bills', 'service_bill_lines', 'service_quotes'] as $key) {
            $this->assertSame(0, $sets[$key]['query']->count(), $key);
        }

        $this->assertSame([$own->number], $sets['service_bookings']['query']->pluck('number')->all());
        $this->assertSame(1, $sets['service_booking_asks']['query']->count());

        foreach (['আবার পানি পড়ছে', 'সুমির নিজের কথা', 'সুমি আক্তার', '1755000002', $visit->number] as $theirs) {
            $this->assertSame([], $all->filter(fn (string $j) => str_contains($j, $theirs))->keys()->all(), $theirs);
        }
    }
}
