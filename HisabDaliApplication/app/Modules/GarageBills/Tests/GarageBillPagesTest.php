<?php

namespace App\Modules\GarageBills\Tests;

use App\Models\BusinessModule;
use App\Modules\GarageBills\Models\GarageBill;
use App\Modules\GarageBills\Models\GarageOutsidePart;
use App\Modules\GarageBills\Support\JobMoney;
use App\Modules\GarageJobs\Models\GarageJob;
use App\Modules\GarageJobs\Support\Lines;
use App\Modules\Parties\Models\Party;
use App\Modules\Stock\Support\Num;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/** M84.03 The pages of bills and of parts from outside, as people use them. Added by hand (batch 47). */
class GarageBillPagesTest extends TestCase
{
    use BillSetup;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpGarage();
    }

    public function test_from_the_advance_to_the_paper_in_bangla_digits(): void
    {
        $job = $this->job();
        $labour = $this->labour($job, 300);
        $part = $this->part($job);
        $this->clean($this->get(route('panel.garage_bills.money', $job)))->assertSee(__('garage_bills.money.advance'));
        $this->post(route('panel.garage_bills.take', $job), ['form_key' => (string) Str::uuid(), 'paid' => '২০০', 'account_id' => $this->cash])->assertSessionHasNoErrors();
        $this->clean($this->get(route('panel.garage_bills.draft', $job)))->assertSee(__('garage_bills.paper.draft_note'))->assertSee('১,০০০')->assertDontSee('+88017115566', false);
        $this->get(route('panel.garage_bills.create', $job))->assertRedirect(route('panel.garage_jobs.show', $job));

        $job = $this->ready($job);
        $this->clean($this->get(route('panel.garage_bills.index')))->assertSee($job->vehicle->label())->assertSee(route('panel.garage_bills.create', $job), false);
        $this->clean($this->get(route('panel.garage_bills.create', $job)))->assertSee('data-bill', false)->assertSee(__('garage_bills.fields.free'));
        $this->post(route('panel.garage_bills.store', $job), [
            'form_key' => (string) Str::uuid(), 'rates' => [(string) $labour->getKey() => '৩৫০', (string) $part->getKey() => '৩৫০'], 'discounts' => [(string) $labour->getKey() => '৫০'], 'discount_type' => 'percent', 'discount_value' => '১০',
            'paid' => '৫০০', 'account_id' => $this->cash, 'rest' => 'later', 'deliver' => '1', 'taken_by' => 'ছোট ভাই',
        ])->assertSessionHasNoErrors()->assertRedirect(route('panel.garage_bills.show', $bill = GarageBill::query()->firstOrFail()));
        // 350 - 50 + 700 = 1,000 less 10 percent.
        $this->assertSame([900, 700, 200], $this->sums($job));
        $this->assertSame([27000, 63000], $bill->lines->pluck('net_paisa')->all());
        $this->assertSame('ছোট ভাই', $job->refresh()->taken_by);

        $this->clean($this->get(route('panel.garage_bills.show', $bill)))->assertSee('৯০০')->assertSee(__('garage_bills.show.pay'));
        foreach (['a5', 'thermal80'] as $paper) {
            $this->clean($this->get(route('panel.garage_bills.paper', [$bill, 'paper' => $paper])))->assertSee($job->vehicle->label())->assertSee('১২,০০০')->assertDontSee('+88017115566', false)->assertDontSee('01711556');
        }
        $this->clean($this->get(route('panel.garage_bills.index', ['tab' => 'owed'])))->assertSee(__('garage_bills.left', ['sum' => '৳২০০']));
        $this->clean($this->get(route('panel.garage_bills.index', ['q' => Str::substr((string) $job->vehicle->label(), -4)])))->assertSee(route('panel.garage_bills.show', $bill), false);
        $this->clean($this->get(route('panel.garage_bills.index', ['tab' => 'all', 'from' => '2026-12-27'])))->assertDontSee(route('panel.garage_bills.show', $bill), false);
        $this->clean($this->get(route('panel.garage_jobs.show', $job)))->assertSee(route('panel.garage_bills.show', $bill), false);

        $this->post(route('panel.garage_bills.undo', $bill), ['reason' => 'দাম ভুল'])->assertSessionHasNoErrors()->assertRedirect(route('panel.garage_jobs.show', $job));
        $this->assertSame(GarageJob::READY, $job->refresh()->step);
        $this->clean($this->get(route('panel.garage_bills.show', $bill)))->assertSee(__('garage_bills.show.gone'));
        $this->post(route('panel.garage_bills.back', $job), ['back' => '৭০০', 'how' => 'back', 'account_id' => $this->cash])->assertSessionHasNoErrors();
        $this->assertSame(0, JobMoney::figures($job)['paid']);
    }

    public function test_what_is_wrong_stands_at_its_box(): void
    {
        $job = $this->job();
        $line = Lines::add($job, ['kind' => 'outside', 'name' => 'লুকিং গ্লাস'], $this->by);
        $this->labour($job, 100);
        $job = $this->ready($job);
        $url = route('panel.garage_bills.store', $job);
        $this->post($url, ['form_key' => (string) Str::uuid(), 'rates' => [(string) $line->getKey() => '']])->assertSessionHasErrors('rates.'.$line->getKey());
        $this->post($url, ['form_key' => (string) Str::uuid(), 'rates' => [(string) $line->getKey() => '৫০০']])->assertSessionHasErrors('yes_how');
        $this->clean($this->get(route('panel.garage_bills.create', $job)))->assertSee(__('garage_bills.fields.yes_how'));
        $this->post($url, ['form_key' => (string) Str::uuid(), 'rates' => [(string) $line->getKey() => '০'], 'paid' => '৯৯৯'])->assertSessionHasErrors('paid');
        $this->post($url, ['form_key' => 'x'])->assertSessionHasErrors('form_key');
        // Dearer than what stands on the card: the box for his yes comes with the refusal, what was typed stays.
        $dear = $this->readyJob();
        $line2 = Lines::of($dear)->firstWhere('kind', 'labour');
        $create = route('panel.garage_bills.create', $dear);
        $this->get($create)->assertOk()->assertDontSee('name="yes_how"', false);
        $this->from($create)->followingRedirects()->post(route('panel.garage_bills.store', $dear), ['form_key' => (string) Str::uuid(), 'rates' => [(string) $line2->getKey() => '৯৮৭']])->assertOk()->assertSee('name="yes_how"', false)->assertSee('৯৮৭');
        $this->assertSame(0, GarageBill::query()->count());
        $this->post($url, ['form_key' => (string) Str::uuid(), 'rates' => [(string) $line->getKey() => '৫০০'], 'yes_how' => 'phone'])->assertSessionHasNoErrors();
        $this->assertSame([600, 0, 600], $this->sums($job));
        $this->assertSame(GarageJob::READY, $job->refresh()->step);
        $this->post(route('panel.garage_bills.deliver', GarageBill::query()->firstOrFail()), [])->assertSessionHasNoErrors();
        $this->assertSame(GarageJob::DELIVERED, $job->refresh()->step);
    }

    public function test_parts_from_outside_on_one_form(): void
    {
        [$one, $two] = [$this->job(), $this->job()];
        $line = Lines::add($two, ['kind' => 'outside', 'name' => 'টায়ার'], $this->by);
        $this->clean($this->get(route('panel.garage_outside.index')))->assertSee(__('garage_bills.outside.none'));
        $this->clean($this->get(route('panel.garage_outside.create', ['job' => $two->getKey(), 'line' => $line->getKey()])))->assertSee('টায়ার');
        $this->clean($this->get(route('panel.garage_jobs.show', $two)))->assertSee(__('garage_bills.job.write_cost'));
        $form = ['form_key' => (string) Str::uuid(), 'day' => '2026-12-26', 'pay' => 'later', 'account_id' => $this->cash, 'rows' => [0 => ['line_id' => (string) $line->getKey(), 'cost' => '১৮০০', 'price' => '২২০০'], 1 => ['job_id' => (string) $two->getKey()], 3 => ['job_id' => (string) $one->getKey(), 'name' => 'বাল্ব', 'qty' => '২', 'cost' => '১০০.৫০']]];
        $this->post(route('panel.garage_outside.store'), $form)->assertSessionHasErrors('party_id');
        $this->post(route('panel.garage_outside.store'), array_replace_recursive($form, ['rows' => [3 => ['cost' => '']]]))->assertSessionHasErrors('rows.3.cost');
        $this->post(route('panel.garage_outside.store'), $form + ['shop_name' => 'নমুনা অটো', 'shop_mobile' => '০১৮১১০০০৯৯৯'])->assertSessionHasNoErrors()->assertRedirect(route('panel.garage_outside.index'));
        $this->assertSame([180000, 10050], [$this->balance('5944', (string) $two->getKey()), $this->balance('5944', (string) $one->getKey())]);
        $this->assertSame('+8801811000999', Party::query()->where('name', 'নমুনা অটো')->value('mobile'));

        $this->clean($this->get(route('panel.garage_outside.index', ['owed' => 1])))->assertSee('১,৮০০')->assertDontSee('01811000999');
        $part = GarageOutsidePart::query()->where('name', 'বাল্ব')->firstOrFail();
        $this->clean($this->get(route('panel.garage_outside.edit', $part)));
        $this->put(route('panel.garage_outside.update', $part), ['qty' => '৩', 'cost' => '১৫০', 'reason' => 'বদল'])->assertSessionHasNoErrors();
        $this->assertSame([15000, 3000], [$part->refresh()->cost_paisa, Num::parse($part->qty, Num::QTY)]);
        $this->post(route('panel.garage_outside.undo', $part), ['reason' => 'ফেরত', 'drop' => '1'])->assertSessionHasNoErrors();
        $this->assertCount(0, Lines::of($one));
        $this->get(route('panel.garage_outside.edit', $part))->assertRedirect(route('panel.garage_jobs.show', $one));
    }

    public function test_who_may_do_what_and_what_a_part_cost_is_seen_by_few(): void
    {
        $job = $this->job();
        $part = $this->buy([['job_id' => (string) $job->getKey(), 'name' => 'ক্লাচ তার', 'cost_paisa' => 13370, 'price_paisa' => 25000]])->first();
        $bill = $this->bill($this->ready($job), ['amount' => '100']);
        $this->clean($this->get(route('panel.garage_jobs.show', $job)))->assertSee('১৩৩.৭০');
        $this->get(route('panel.garage_bills.paper', $bill))->assertDontSee('১৩৩.৭০');

        $this->only(['service.garage.bill.record', 'service.garage.job.view']);

        foreach ([route('panel.garage_jobs.show', $job), route('panel.garage_outside.index'), route('panel.garage_outside.edit', $part), route('panel.garage_bills.show', $bill), route('panel.garage_bills.paper', $bill)] as $url) {
            $this->clean($this->get($url))->assertDontSee('১৩৩.৭০')->assertDontSee('133.70');
        }

        $this->post(route('panel.garage_bills.undo', $bill), ['reason' => 'দাম ভুল'])->assertForbidden();
        $this->post(route('panel.garage_bills.back', $job), ['back' => '1', 'how' => 'keep'])->assertForbidden();
        $this->get(route('panel.garage_report.index'))->assertForbidden();
        $this->only(['service.garage.work.record']);
        $this->get(route('panel.garage_bills.index'))->assertForbidden();
        $this->get(route('panel.garage_outside.index'))->assertForbidden();
        $this->asOwner();
        BusinessModule::query()->where('business_id', $this->garage->getKey())->where('module', 'M84')->update(['enabled' => false]);
        $this->garage->unsetRelations();
        $this->freshAccess();
        $this->assertNotSame(200, $this->get(route('panel.garage_bills.index'))->status());
    }

    public function test_lists_ask_the_same_number_of_questions(): void
    {
        $ask = function (): int {
            DB::enableQueryLog();
            DB::flushQueryLog();
            $this->get(route('panel.garage_bills.index', ['tab' => 'all']))->assertOk();

            return tap(count(DB::getQueryLog()), fn () => DB::disableQueryLog());
        };
        $this->bill($this->readyJob());
        $ask();
        $few = $ask();
        $this->bill($this->readyJob());
        $this->bill($this->readyJob());
        $this->assertLessThanOrEqual($few + 1, $ask());
    }

    public function test_every_page_in_english(): void
    {
        $job = $this->readyJob();
        $part = $this->buy([['job_id' => (string) $this->job()->getKey(), 'name' => 'Cable', 'cost_paisa' => 1000]])->first();
        $this->withSession(['locale' => 'en']);
        app()->setLocale('en');
        $pages = [route('panel.garage_bills.create', $job), route('panel.garage_bills.draft', $job), route('panel.garage_bills.money', $job), route('panel.garage_outside.create'), route('panel.garage_outside.index'), route('panel.garage_outside.edit', $part)];
        array_map(fn (string $u) => $this->clean($this->get($u)), $pages);
        $bill = $this->bill($job);
        array_map(fn (string $u) => $this->clean($this->get($u)), [route('panel.garage_bills.show', $bill), route('panel.garage_bills.paper', $bill), route('panel.garage_bills.index', ['tab' => 'owed'])]);
    }
}
