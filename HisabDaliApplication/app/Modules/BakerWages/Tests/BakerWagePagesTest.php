<?php

namespace App\Modules\BakerWages\Tests;

use App\Models\BusinessModule;
use App\Modules\BakerWages\Models\BakerWagePayment;
use App\Modules\BakerWages\Models\BakerWageRate;
use App\Modules\BakerWages\Models\BakerWageRun;
use App\Modules\BakerWages\Support\Makers;
use App\Modules\BakerWages\Support\Work;
use App\Modules\Hr\Support\Employees;
use App\Modules\Payroll\Support\Structures;
use App\Modules\Purchases\Support\Suppliers;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

/** M67.05 The pages: rates, who made it, reckon, pay, slip, taking back, report, and who may see them. Added by hand (batch 40). */
class BakerWagePagesTest extends TestCase
{
    use MakerSetup;
    use RefreshDatabase;

    public function test_the_whole_way_through_the_pages_with_bangla_digits(): void
    {
        $base = '/panel/baker_wages';
        $this->clean($this->get($base));
        $this->post('/panel/baker_wage_rates', ['item_id' => $this->goods['rasgulla'], 'basis' => 'qty', 'per_qty' => '১০০', 'rate' => '৫০.৫০', 'starts_on' => '2027-01-01'])->assertRedirect('/panel/baker_wage_rates')->assertSessionHasNoErrors();
        $rate = BakerWageRate::query()->sole();
        $this->assertSame([50_50, '100.000', 'qty'], [$rate->rate_paisa, (string) $rate->per_qty, $rate->basis]);
        $this->from('/panel/baker_wage_rates/create')->post('/panel/baker_wage_rates', ['basis' => 'qty', 'rate' => '5', 'starts_on' => '2027-01-02'])->assertSessionHasErrors('per_qty');
        $this->put('/panel/baker_wage_rates/'.$rate->id, ['item_id' => $this->goods['rasgulla'], 'basis' => 'qty', 'per_qty' => '100', 'rate' => '60', 'starts_on' => '2027-01-01'])->assertRedirect('/panel/baker_wage_rates');

        $batch = $this->bake('rasgulla', 200);
        $this->clean($this->get($base))->assertSee('name="batches[]"', false);
        $this->post($base.'/give', ['party_id' => (string) $this->karim->id, 'batches' => [(string) $batch->id]])->assertSessionHas('success');
        $this->post($base.'/batches/'.$batch->id, ['people' => [['id' => (string) $this->karim->id, 'share' => '২'], ['id' => (string) $this->rahim->id, 'share' => '1'], ['id' => '', 'share' => '']]])->assertSessionHasNoErrors()->assertSessionHas('success');
        $this->assertEquals([(string) $this->karim->id => 2, (string) $this->rahim->id => 1], Work::shares($batch->fresh()));
        $this->clean($this->get($base.'/batches/'.$batch->id));

        $this->clean($this->get($base.'/reckon'));
        $key = (string) Str::uuid();
        $rows = [(string) $this->karim->id => ['on' => 1, 'seen' => 80_00, 'add' => '২০', 'add_words' => 'Night'], (string) $this->rahim->id => ['seen' => 40_00]];
        $this->post($base.'/reckon', ['to' => '2027-01-14', 'form_key' => $key, 'rows' => $rows])->assertSessionHasNoErrors();
        $run = BakerWageRun::query()->sole();
        $this->assertSame([100_00, 80_00], [$run->total_paisa, $run->work_paisa]);

        foreach (['', '/reckon', '/pay', '/people/'.$this->karim->id, '/runs/'.$run->id, '/runs/'.$run->id.'/slip', '/runs/'.$run->id.'/slip?paper=thermal80', '/batches/'.$batch->id, '/report', '/report?by=good', '/report?by=maker'] as $page) {
            $this->clean($this->get($base.$page));
            str_contains($page, 'slip') || $this->english($base.$page);
        }
        foreach (['', '/create', '/'.$rate->id.'/edit'] as $page) {
            $this->clean($this->get('/panel/baker_wage_rates'.$page));
            $this->english('/panel/baker_wage_rates'.$page);
        }

        $pay = ['account_id' => $this->cash, 'day' => '2027-01-14', 'form_key' => (string) Str::uuid(), 'pay' => [(string) $this->karim->id => ['on' => 1, 'amount' => '১০০']]];
        $this->post($base.'/pay', $pay)->assertSessionHasNoErrors();
        $this->post($base.'/pay', $pay);
        $payment = BakerWagePayment::query()->sole();
        $this->assertSame(0, $this->owedTo($this->karim));
        $this->clean($this->get('/panel/vouchers/'.$payment->voucher_id))->assertSee(route('panel.baker_wages.person', $this->karim), false);
        $this->post($base.'/payments/'.$payment->id.'/undo', ['reason' => 'Written wrongly'])->assertSessionHas('success');
        $this->post($base.'/runs/'.$run->id.'/undo', ['reason' => 'Written wrongly'])->assertSessionHas('success');
        $this->assertSame([0, 0], [$this->owedTo($this->karim), $this->net('5140')]);

        foreach (['pdf', 'xlsx', 'csv'] as $format) {
            $this->get($base.'/report?by=good&export='.$format)->assertOk();
        }
    }

    public function test_who_may_see_and_write_wages(): void
    {
        $this->rate(null, 300, 'batch');
        $this->bake('rasgulla', 100, ['maker_party_id' => (string) $this->karim->id]);
        $run = $this->reckon([$this->karim])->first();
        $this->only(['commerce.bakery.batch.view', 'commerce.bakery.batch.record', 'core.ledger.voucher.view', 'core.ledger.account.view']);

        foreach (['/panel/baker_wages', '/panel/baker_wages/people/'.$this->karim->id, '/panel/baker_wages/report', '/panel/baker_wage_rates', '/panel/vouchers/'.$run->voucher_id] as $page) {
            $this->assertContains($this->get($page)->getStatusCode(), [403, 404], $page);
        }

        $this->only(['commerce.bakery.wage.view']);
        $this->get('/panel/baker_wages')->assertOk()->assertDontSee('/panel/baker_wages/reckon');
        $this->get('/panel/baker_wages/reckon')->assertForbidden();
        $this->post('/panel/baker_wages/people', ['name' => 'Selim'])->assertForbidden();
        $this->post('/panel/baker_wages/runs/'.$run->id.'/undo', ['reason' => 'Written wrongly'])->assertForbidden();
    }

    public function test_another_shop_and_a_shop_without_the_module(): void
    {
        $this->rate(null, 300, 'batch');
        $batch = $this->bake('rasgulla', 100, ['maker_party_id' => (string) $this->karim->id]);
        $run = $this->reckon([$this->karim])->first();
        $supplier = Suppliers::quickAdd($this->business, 'Flour shop');
        $this->get('/panel/baker_wages/people/'.$supplier->id)->assertNotFound();
        [$other, $shop] = $this->owner('bakery');
        $this->bakeryOn($shop, ['M79']);
        $this->asMember($other, $shop);

        foreach (['/people/'.$this->karim->id, '/runs/'.$run->id, '/batches/'.$batch->id] as $page) {
            $this->get('/panel/baker_wages'.$page)->assertNotFound();
        }

        BusinessModule::query()->withoutGlobalScopes()->where('business_id', $shop->id)->where('module', 'M67')->update(['enabled' => false]);
        $this->freshAccess();
        $this->assertNotSame(200, $this->get('/panel/baker_wages')->getStatusCode());
    }

    public function test_somebody_with_a_salary_is_not_paid_here_unless_it_is_said(): void
    {
        $this->rate(null, 300, 'batch');
        $employee = Employees::create($this->business, ['name' => 'Karim', 'mobile' => null, 'pay_kind' => 'monthly', 'joined_on' => '2026-01-01'], null, $this->by);
        $employee->forceFill(['party_id' => $this->karim->getKey()])->save();
        Structures::add($employee->load('business'), '2026-01-01', ['kind' => 'monthly', 'basic_paisa' => 1000000, 'allowances' => [], 'pieces' => [], 'over_way' => 'none', 'over_times' => 0, 'over_paisa' => 0, 'commission_from' => 'hand', 'commission_bp' => 0, 'absence_by' => 'none'], null, $this->by);
        $this->bake('rasgulla', 100, ['maker_party_id' => (string) $this->karim->id]);
        $this->refuses('in_hr', fn () => $this->reckon([$this->karim]));
        $this->clean($this->get('/panel/baker_wages/people/'.$this->karim->id))->assertSee('name="on"', false);
        $this->post('/panel/baker_wages/people/'.$this->karim->id.'/here', ['on' => 1])->assertSessionHas('success');
        $this->business->refresh();
        $this->assertSame([(string) $this->karim->id], Makers::settings($this->business)['here']);
        $this->assertSame(300_00, $this->reckon([$this->karim])->first()->total_paisa);
    }
}
