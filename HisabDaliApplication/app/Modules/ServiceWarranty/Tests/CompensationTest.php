<?php

namespace App\Modules\ServiceWarranty\Tests;

use App\Modules\Commission\Models\SellerLedgerEntry;
use App\Modules\Commission\Support\SellerLedger;
use App\Modules\Complaints\Models\Complaint;
use App\Modules\Complaints\Support\Complaints;
use App\Modules\ServiceBookings\Models\ServiceBooking;
use App\Modules\ServiceCatalog\Support\ServiceSettings;
use App\Modules\ServiceWarranty\Models\ServiceCompensation as Row;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** M81.13 Compensation: off, its limit, one for a job, paid by hand with a reference, the provider's account, taken back. Added by hand (batch 24). */
class CompensationTest extends TestCase
{
    use RefreshDatabase, WarrantyTestSetup;

    private const ON = ['comp_on' => 1, 'comp_percent' => 50, 'comp_max_paisa' => 100000];

    private function complaint(ServiceBooking $b): Complaint
    {
        return Complaints::openForService($b, 'damage', 'দেয়াল ভেঙে গেছে', [], (string) $this->buyer->id);
    }

    /** @param array<string, mixed> $data */
    private function decide(Complaint $c, array $data = [])
    {
        return $this->post(route('admin.service_compensations.decide', $c->number), $data + ['comp_amount' => '২০০', 'comp_reason' => 'দেয়াল ভাঙার প্রমাণ আছে']);
    }

    private function owes(): int
    {
        return SellerLedger::account((string) $this->cool->business_id)->balance_paisa;
    }

    public function test_it_is_off_at_the_start(): void
    {
        $c = $this->complaint($this->job('done'));
        $this->signInAdmin();
        $this->get(route('admin.complaints.show', $c->number))->assertOk()->assertSee(__('service_warranty.errors.comp_off'));
        $this->decide($c)->assertSessionHasErrors('comp');
        $this->assertSame(0, Row::query()->count());
    }

    public function test_the_switch_needs_the_percent_and_the_amount(): void
    {
        $this->signInAdmin();
        ServiceSettings::fake(null);
        $all = ServiceSettings::all();
        $form = fn (array $over) => array_filter(array_map(fn ($v) => is_bool($v) ? (int) $v : $v, array_diff_key($all, array_flip(ServiceSettings::MONEY)))) + $over + array_intersect_key($all, ServiceSettings::RANGES);
        $save = fn (array $over) => $this->from(route('admin.services.settings'))->put(route('admin.services.settings.save'), $over + ['slots' => "৯-১১\n১১-১৩"] + $form([]));
        $save(['comp_on' => 1])->assertSessionHasErrors('comp_on');
        $save(['comp_on' => 1, 'comp_percent' => '৫০'])->assertSessionHasErrors('comp_on');
        $save(['comp_on' => 1, 'comp_max' => '৫০০০'])->assertSessionHasErrors('comp_on');
        $save(['comp_on' => 1, 'comp_percent' => '১০১', 'comp_max' => '5000'])->assertSessionHasErrors('comp_percent');
        $save(['comp_on' => 1, 'comp_percent' => '৫০', 'comp_max' => '৫০০০', 'claim_hours' => '১২', 'claims_max' => '২'])->assertSessionHasNoErrors();
        $this->assertSame([1, 50.0, 500000, 12, 2], [ServiceSettings::get('comp_on'), (float) ServiceSettings::get('comp_percent'), ServiceSettings::get('comp_max_paisa'), ServiceSettings::get('claim_hours'), ServiceSettings::get('claims_max')]);
        $this->get(route('admin.services.settings'))->assertOk()->assertSee(__('service_settings.groups.warranty.title'));
        ServiceSettings::fake();
    }

    public function test_an_admin_decides_within_the_limit_once_and_both_hear_of_it(): void
    {
        $this->rules(self::ON);
        $c = $this->complaint($this->job('done'));
        $this->signInAdmin();
        // The bill is ৳500: at most ৳250.
        $this->get(route('admin.complaints.show', $c->number))->assertOk()->assertSee('৳২৫০');
        $this->decide($c, ['comp_amount' => '২৫১'])->assertSessionHasErrors('comp');
        $this->decide($c, ['comp_reason' => ''])->assertSessionHasErrors('comp_reason');
        $this->decide($c, ['comp_amount' => '২৫০'])->assertSessionHasNoErrors();
        $row = Row::query()->sole();
        $this->assertSame([25000, 25000, 50000, Row::DECIDED], [$row->amount_paisa, $row->limit_paisa, $row->bill_paisa, $row->state]);
        $this->decide($c, ['comp_amount' => '১০'])->assertSessionHasErrors('comp');
        $this->assertSame(0, $this->owes());
        $this->get(route('admin.service_compensations.index'))->assertOk()->assertSee($c->number)->assertSee('৳২৫০');
        $this->get(route('admin.service_board.index'))->assertOk()->assertViewHas('queues', fn (array $q) => $q['compensations']['count'] === 1);
        $this->assertSame([1, 1], [$this->title($this->buyer->id, __('service_warranty.notice.buyer.comp_decided.title', [], 'bn')), $this->title($this->cool->business->owner_id, __('service_warranty.notice.provider.comp_decided.title', [], 'bn'))]);
        $this->asBuyer();
        $this->get(route('complaints.show', $c->number))->assertOk()->assertSee('৳২৫০.০০ ক্ষতিপূরণ ঠিক করেছে');
        $this->asProvider();
        $this->get(route('panel.complaints.show', $c->number))->assertOk()->assertSee('৳২৫০.০০ ক্ষতিপূরণ ঠিক হয়েছে');
    }

    public function test_paid_by_hisabdali_it_is_a_due_of_the_provider_and_goes_back_when_it_is_taken_back(): void
    {
        $this->rules(self::ON);
        $b = $this->job('done');
        $c = $this->complaint($b);
        $this->signInAdmin();
        $this->decide($c);
        $row = Row::query()->sole();
        $paid = fn (array $data) => $this->post(route('admin.service_compensations.paid', $row->id), $data);
        $paid(['comp_from' => 'hisabdali', 'comp_method' => 'bkash'])->assertSessionHasErrors('comp_reference');
        $paid(['comp_from' => 'hisabdali', 'comp_method' => 'bkash', 'comp_reference' => 'TRX9K2'])->assertSessionHasNoErrors();
        $paid(['comp_from' => 'hisabdali', 'comp_method' => 'bkash', 'comp_reference' => 'TRX9K2'])->assertSessionHasNoErrors();
        $this->assertSame([Row::PAID, 'TRX9K2', 20000], [$row->refresh()->state, $row->reference, $this->owes()]);
        $entry = SellerLedgerEntry::query()->where('business_id', $this->cool->business_id)->sole();
        $this->assertSame([SellerLedgerEntry::ADJUSTMENT, 20000], [$entry->kind, $entry->amount_paisa]);
        $this->assertStringContainsString($b->number, $entry->note);
        $this->post(route('admin.service_compensations.back', $row->id), ['comp_why' => 'ভুল মানুষকে দেওয়া হয়েছে'])->assertSessionHasNoErrors();
        $this->post(route('admin.service_compensations.back', $row->id), ['comp_why' => 'ভুল মানুষকে দেওয়া হয়েছে'])->assertSessionHasNoErrors();
        $this->assertSame([Row::CANCELLED, 0, 2], [$row->refresh()->state, $this->owes(), SellerLedgerEntry::query()->count()]);
        // Another sum can be decided now.
        $this->decide($c, ['comp_amount' => '100'])->assertSessionHasNoErrors();
    }

    public function test_paid_by_the_provider_nothing_is_owed(): void
    {
        $this->rules(self::ON);
        $c = $this->complaint($this->job('done'));
        $this->signInAdmin();
        $this->decide($c);
        $row = Row::query()->sole();
        $this->post(route('admin.service_compensations.paid', $row->id), ['comp_from' => 'provider', 'comp_method' => 'cash', 'comp_reference' => 'রসিদ ১২'])->assertSessionHasNoErrors();
        $this->assertSame([Row::PAID, 0, 0], [$row->refresh()->state, $this->owes(), SellerLedgerEntry::query()->count()]);
        app()->setLocale('en');
        $this->get(route('admin.service_compensations.index', ['status' => 'all']))->assertOk()->assertSee('by the provider')->assertDontSee('service_warranty.');
        $this->get(route('admin.complaints.show', $c->number))->assertOk()->assertDontSee('service_warranty.');
    }

    public function test_a_late_complaint_and_one_of_the_provider_have_none_and_only_some_admins_may_decide(): void
    {
        $this->rules(self::ON + ['comp_days' => 1]);
        $b = $this->job('done');
        $this->at('2026-12-30 13:00');
        $c = $this->complaint($b);
        $own = Complaints::openByProvider($b, (string) $this->cool->business_id, 'not_paid', 'টাকা দেননি', [], null);
        $this->signInAdmin();
        $this->decide($c)->assertSessionHasErrors('comp');
        $this->decide($own)->assertSessionHasErrors('comp');
        $this->rules(self::ON);
        $this->signInAdmin(['read_only']);
        $this->decide($c)->assertForbidden();
        $this->assertSame(0, Row::query()->count());
    }
}
