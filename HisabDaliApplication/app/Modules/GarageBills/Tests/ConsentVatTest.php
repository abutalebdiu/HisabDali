<?php

namespace App\Modules\GarageBills\Tests;

use App\Modules\GarageBills\Support\JobMoney;
use App\Modules\GarageJobs\Models\GarageJob;
use App\Modules\GarageJobs\Models\GarageJobConsent;
use App\Modules\GarageJobs\Support\Consents;
use App\Modules\GarageJobs\Support\Lines;
use App\Modules\Vat\Models\VatRate;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/** M84.02, M84.03 The estimate, the yes of the customer and the check at the bill speak of what he pays, VAT with it. Added by hand (batch 51). */
class ConsentVatTest extends TestCase
{
    use BillSetup;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpGarage();
        $this->vat(false);
    }

    private function vat(bool $inside): void
    {
        $rate = VatRate::query()->forceCreate(['business_id' => $this->garage->getKey(), 'name' => $inside ? '১৫% ভেতরে' : '১৫%', 'percent' => 15, 'kind' => 'standard', 'active' => true]);
        $this->garage->forceFill(['settings' => ['vat' => ['enabled' => true, 'registration' => 'registered', 'default_rate_id' => (string) $rate->getKey(), 'prices_include_vat' => $inside]] + (array) $this->garage->fresh()->settings])->save();
    }

    /** ৳300 labour and two brake shoes at ৳350, not agreed to yet. */
    private function card(): GarageJob
    {
        $job = $this->job();
        $this->labour($job, 300);
        $this->part($job);

        return $job->refresh();
    }

    public function test_the_card_the_paper_and_the_words_show_the_vat_and_the_yes_is_for_all_of_it(): void
    {
        $job = $this->card();
        $page = $this->clean($this->get(route('panel.garage_jobs.show', $job)));
        $page->assertSee('ভ্যাট')->assertSee('৳১৫০')->assertSee('৳১,১৫০')->assertSee('value="১১৫০"', false)->assertSee('আনুমানিক মোট: ৳১,১৫০');
        $this->clean($this->get(route('panel.garage_jobs.estimate', $job)))->assertSee('ভ্যাট')->assertSee('১,১৫০');
        $this->clean($this->get(route('panel.garage_jobs.slip', $job)))->assertSee('১,১৫০');
        $this->assertSame([1150, 0, 1150], $this->sums($job));
        $this->owner->forceFill(['locale' => 'en'])->save();
        $this->clean($this->withSession(['locale' => 'en'])->get(route('panel.garage_jobs.show', $job)));

        $this->post(route('panel.garage_jobs.yes', $job), ['agreed' => '১১৫০', 'how' => 'phone', 'start' => 1])->assertSessionHasNoErrors();
        $yes = GarageJobConsent::query()->sole();
        $this->assertSame([115000, 115000, true], [$yes->agreed_paisa, $yes->estimate_paisa, $yes->with_vat]);
        $this->assertFalse(Consents::missing($job->refresh()));
        // The bill comes to just that, so nobody is asked again.
        $bill = $this->bill($this->ready($job));
        $this->assertSame(115000, (int) $bill->voucher->total_paisa);
    }

    public function test_a_yes_to_the_sum_without_vat_does_not_cover_the_bill(): void
    {
        $job = $this->card();
        Consents::give($job, ['agreed_paisa' => 100000, 'how' => 'here'], $this->by);
        $this->assertTrue(Consents::missing($job->refresh()));
        DB::table('garage_jobs')->where('id', $job->getKey())->update(['step' => 'ready', 'state' => 'ready', 'ready_at' => now()]);
        $this->clean($this->get(route('panel.garage_bills.create', $job->refresh())))->assertSee('name="yes_how"', false);
        $this->refused('ask_yes', fn () => $this->bill($job));
        $this->bill($job, ['yes_how' => 'phone']);
        $this->assertSame([100000, 115000], GarageJobConsent::query()->orderBy('agreed_paisa')->pluck('agreed_paisa')->all());
    }

    public function test_a_yes_of_before_stays_what_it_was(): void
    {
        $job = $this->card();
        DB::table('garage_job_consents')->insert(['id' => (string) Str::uuid(), 'job_id' => $job->getKey(), 'business_id' => $this->garage->getKey(), 'agreed_paisa' => 100000, 'estimate_paisa' => 100000, 'how' => 'here', 'said_on' => '2026-12-26', 'created_by' => $this->by, 'created_at' => now()]);
        $this->assertFalse(Consents::missing($job));
        $this->clean($this->get(route('panel.garage_jobs.show', $job)))->assertSee('ভ্যাট ছাড়া');
        DB::table('garage_jobs')->where('id', $job->getKey())->update(['step' => 'ready', 'state' => 'ready', 'ready_at' => now()]);
        $this->assertSame(115000, (int) $this->bill($job->refresh())->voucher->total_paisa);
        $this->assertSame(1, GarageJobConsent::query()->count());
    }

    public function test_prices_that_hold_the_vat_and_a_garage_without_it(): void
    {
        $job = $this->card();
        $this->vat(true);
        $pays = Lines::pays($job, $this->garage);
        $this->assertSame([100000, 13043, 0, 100000], [$pays['sum'], $pays['vat'], $pays['added'], $pays['pays']]);
        $this->assertSame($pays['vat'], JobMoney::draft($job)['vat']);
        $this->clean($this->get(route('panel.garage_jobs.show', $job)))->assertSee('এর মধ্যে ভ্যাট ৳১৩০.৪৩');
        $this->garage->forceFill(['settings' => array_diff_key((array) $this->garage->fresh()->settings, ['vat' => 1])])->save();
        $this->clean($this->get(route('panel.garage_jobs.show', $job)))->assertDontSee('এর মধ্যে ভ্যাট')->assertSee('৳১,০০০');
        $this->assertSame([0, 100000], [Lines::pays($job)['vat'], Lines::pays($job)['pays']]);
    }
}
