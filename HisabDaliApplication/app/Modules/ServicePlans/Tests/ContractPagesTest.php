<?php

namespace App\Modules\ServicePlans\Tests;

use App\Models\User;
use App\Modules\EduStudents\Tests\PageWalk;
use App\Modules\ServiceCatalog\Support\Slots;
use App\Modules\ServicePlans\Models\ContractPayment;
use App\Modules\ServicePlans\Models\ServiceContract;
use App\Modules\ServicePlans\Models\ServicePlan;
use App\Modules\ServicePlans\Support\Contracts;
use App\Modules\ServicePlans\Support\Plans;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use Tests\TestCase;

/** M81.16 The pages of yearly contracts: for the provider, the buyer and the admin; who sees what. Added by hand (batch 48). */
class ContractPagesTest extends TestCase
{
    use ContractTestSetup;
    use PageWalk;
    use RefreshDatabase;

    /** @param array<string, mixed> $over @return array<string, mixed> */
    private function form(array $over = []): array
    {
        return $over + ['name' => 'এসির দেখাশোনা', 'service' => $this->item->getKey().':'.$this->item->options[0]->getKey(), 'work' => "ফিল্টার ধোয়া\nপানির লাইন", 'not_included' => 'গ্যাস', 'months' => '১২', 'visits' => '৪', 'price' => '২,০০০', 'tier_from' => '৩', 'tier_price' => '১৮০০.৫০',
            'pay_parts' => '২', 'callouts' => '১', 'labour_percent' => '১০', 'parts_percent' => '', 'state' => 'on'];
    }

    public function test_a_provider_makes_a_package_with_bangla_digits(): void
    {
        $this->asProvider();
        $this->get(route('panel.service_plans.index'))->assertOk();
        $this->get(route('panel.service_plans.create'))->assertOk()->assertDontSee('value="২,০০০', false);
        $this->post(route('panel.service_plans.store'), $this->form())->assertSessionHasNoErrors()->assertRedirect(route('panel.service_plans.index'));
        $plan = ServicePlan::query()->withoutGlobalScope('business')->sole();
        $this->assertSame([12, 4, 200000, 3, 180050, 2, 1, 1000, 0, 'on'], [$plan->months, $plan->visits, $plan->price_paisa, $plan->tier_from, $plan->tier_paisa, $plan->pay_parts, $plan->callouts, $plan->labour_bp, $plan->parts_bp, $plan->state]);

        foreach (['service' => (string) Str::uuid(), 'visits' => '61', 'price' => '0', 'tier_price' => '', 'work' => 'ফোন ০১৭১২৩৪৫৬৭৮'] as $field => $value) {
            $this->post(route('panel.service_plans.store'), $this->form([$field => $value]))->assertSessionHasErrors($field);
        }

        $this->put(route('panel.service_plans.update', $plan), $this->form(['price' => '2500', 'state' => 'off']))->assertSessionHasNoErrors();
        $this->assertSame([250000, 'off'], [$plan->refresh()->price_paisa, $plan->state]);
        $this->get(route('panel.service_plans.edit', $plan))->assertOk()->assertSee('এসির দেখাশোনা');
        $this->delete(route('panel.service_plans.destroy', $plan))->assertSessionHas('success');
        $this->assertSame(0, ServicePlan::query()->withoutGlobalScope('business')->count());
    }

    public function test_on_only_for_who_can_be_booked_within_the_limits(): void
    {
        $this->asProvider();
        $this->cool->forceFill(['resting' => true])->save();
        $this->post(route('panel.service_plans.store'), $this->form())->assertSessionHasErrors('state');
        $this->post(route('panel.service_plans.store'), $this->form(['state' => 'draft']))->assertSessionHasNoErrors();
        $this->cool->forceFill(['resting' => false])->save();
        // 2,000 for 4 visits = 500 a visit.
        $this->rules(['limits_on' => true]);
        $this->item->options[0]->forceFill(['max_paisa' => 40000])->save();
        $this->post(route('panel.service_plans.store'), $this->form())->assertSessionHasErrors('price');
        $this->item->options[0]->forceFill(['max_paisa' => 50000])->save();
        $this->post(route('panel.service_plans.store'), $this->form())->assertSessionHasNoErrors();
    }

    public function test_a_buyer_goes_the_whole_way(): void
    {
        $plan = $this->package();
        $this->get(route('services.show', $this->item->slug))->assertOk()->assertSee('এসির সারা বছরের দেখাশোনা');
        $this->get(route('services.provider', $this->cool->slug))->assertOk()->assertSee(route('services.plan', $plan->getKey()));
        $this->get(route('services.provider', $this->cold->slug))->assertOk()->assertDontSee('এসির সারা বছরের দেখাশোনা');
        // A visitor sees the price and logs in; three units have another price.
        $this->get(route('services.plan', [$plan->getKey(), 'n' => '৩']))->assertOk()->assertSee('৳৫,৪০০')->assertSee(route('login'));
        $this->post(route('services.plan.ask', $plan->getKey()))->assertRedirect(route('login'));

        $this->asBuyer();
        $send = ['n' => '৩', 'units' => ['বসার ঘর', '', ''], 'district' => 'dhaka', 'upazila' => 'সাভার', 'address' => 'বাড়ি ১২, কলেজ রোড, ৩ তলা', 'wish_month' => '2026-12', 'seen' => '540000', 'form_key' => (string) Str::uuid(), 'agree' => '1'];
        $this->post(route('services.plan.ask', $plan->getKey()), ['agree' => null] + $send)->assertSessionHasErrors('agree');
        $this->post(route('services.plan.ask', $plan->getKey()), $send)->assertSessionHasNoErrors();
        $c = ServiceContract::query()->sole();
        $this->assertSame(['বসার ঘর', '২ নম্বর', '৩ নম্বর'], $c->units->pluck('name')->all());
        $this->get(route('account.service_contracts.index'))->assertOk()->assertSee($c->planName());

        // The provider sees the place, and the house and the number only after a yes.
        $this->asProvider();
        $this->get(route('panel.service_contracts.index'))->assertOk()->assertSee($c->planName());
        $html = (string) $this->get(route('panel.service_contracts.show', $c->number))->assertOk()->assertSee('সাভার')->getContent();
        $this->assertStringNotContainsString('কলেজ রোড', $html);
        $this->assertStringNotContainsString('1755667788', $html);
        $this->post(route('panel.service_contracts.accept', $c->number))->assertSessionHas('success');
        $this->get(route('panel.service_contracts.show', $c->number))->assertOk()->assertSee('কলেজ রোড')->assertSee('01755667788');
        $this->post(route('panel.service_contracts.take', $c->number), ['amount' => '৩,০০০', 'method' => 'bkash', 'taken_on' => '2026-12-27', 'form_key' => (string) Str::uuid()])->assertSessionHasNoErrors();
        $this->post(route('panel.service_contracts.take', $c->number), ['amount' => '3000', 'method' => 'cash', 'taken_on' => '2026-12-27', 'form_key' => (string) Str::uuid()])->assertSessionHasErrors('amount');
        $payment = ContractPayment::query()->sole();
        $this->get(route('panel.service_contracts.receipt', [$c->number, $payment->getKey()]))->assertOk()->assertSee('৳৩,০০০')->assertSee('৳২,৪০০')->assertDontSee('01755667788');

        // The buyer picks a day; the booking page says which contract it is.
        $this->asBuyer();
        $visit = $c->visits()->first();
        $this->get(route('account.service_contracts.visit', [$c->number, 'visit' => $visit->getKey()]))->assertOk()->assertSee('2026-12-28|11-13');
        $this->post(route('account.service_contracts.book', $c->number), ['visit' => $visit->getKey(), 'when' => '2027-02-28|11-13', 'form_key' => (string) Str::uuid()])->assertSessionHasErrors();
        $this->post(route('account.service_contracts.book', $c->number), ['visit' => $visit->getKey(), 'when' => '2026-12-28|11-13', 'form_key' => (string) Str::uuid()])->assertSessionHasNoErrors();
        $number = $visit->refresh()->booking->number;
        $this->get(route('services.booking', $number))->assertOk()->assertSee(__('service_contracts.job.price'))->assertSee('মজুরিতে ১০%');
        $this->asProvider();
        $this->get(route('panel.service_bookings.show', $number))->assertOk()->assertSee(__('service_contracts.job.price'))->assertSee('মজুরিতে ১০%');
        $this->get(route('panel.service_bookings.index'))->assertOk()->assertSee(__('service_contracts.job.price'));
    }

    public function test_an_early_end_over_the_pages(): void
    {
        $c = $this->running();
        $this->asProvider();
        $this->post(route('panel.service_contracts.take', $c->number), ['amount' => '2000', 'method' => 'cash', 'taken_on' => '2026-12-27', 'form_key' => (string) Str::uuid()])->assertSessionHasNoErrors();
        $this->asBuyer();
        $this->post(route('account.service_contracts.end', $c->number), ['reason' => ''])->assertSessionHasErrors('reason');
        $this->post(route('account.service_contracts.end', $c->number), ['reason' => 'বাসা বদলাচ্ছি'])->assertSessionHasNoErrors();
        $this->asProvider();
        $this->get(route('panel.service_contracts.index', ['show' => 'back']))->assertOk()->assertSee($c->planName());
        $this->post(route('panel.service_contracts.back', $c->number), ['back' => '১৫০০'])->assertSessionHasNoErrors();
        $this->post(route('panel.service_contracts.give', $c->number), ['method' => 'cash'])->assertSessionHasErrors('method');
        $this->asBuyer();
        $this->get(route('account.service_contracts.show', $c->number))->assertOk()->assertSee('৳১,৫০০')->assertSee(__('service_contracts.back.agree'));
        $this->post(route('account.service_contracts.agree', $c->number), ['seen' => '150000'])->assertSessionHasNoErrors();
        $this->asProvider();
        $this->post(route('panel.service_contracts.give', $c->number), ['method' => 'cash'])->assertSessionHasNoErrors();
        $this->assertNotNull($c->refresh()->settled_at);
        $this->post(route('panel.service_contracts.undo_back', $c->number), ['reason' => 'ভুল লেখা হয়েছে'])->assertSessionHasNoErrors();
        $this->assertNull($c->refresh()->settled_at);
    }

    public function test_nobody_else_sees_a_contract(): void
    {
        $c = $this->running();
        $this->asBuyer(User::factory()->create());
        foreach (['show', 'print', 'visit', 'renewal'] as $page) {
            $this->get(route('account.service_contracts.'.$page, $c->number))->assertNotFound();
        }
        $this->post(route('account.service_contracts.end', $c->number), ['reason' => 'অন্যের চুক্তি'])->assertNotFound();
        $this->asProvider($this->cold);
        $this->get(route('panel.service_contracts.show', $c->number))->assertNotFound();
        $this->post(route('panel.service_contracts.end', $c->number), ['reason' => 'অন্যের চুক্তি'])->assertNotFound();
        $this->get(route('panel.service_plans.edit', $c->service_plan_id))->assertNotFound();

        // Who may only look has no buttons that work.
        $routes = collect(Route::getRoutes()->getRoutes())->filter(fn ($r) => str_starts_with((string) $r->getName(), 'panel.service_contracts.') || str_starts_with((string) $r->getName(), 'panel.service_plans.'));
        foreach ($routes as $r) {
            $this->assertContains('permission:commerce.service.plan.'.($r->methods()[0] === 'GET' && ! preg_match('/create|edit/', $r->getName()) ? 'view' : 'manage'), $r->gatherMiddleware(), $r->getName());
            $this->assertContains('module:M81', $r->gatherMiddleware());
        }
    }

    public function test_an_admin_looks_and_takes_a_package_down(): void
    {
        $c = $this->running();
        $this->signInAdmin(['operations']);
        $this->get(route('admin.service_board.index'))->assertOk()->assertSee(route('admin.service_contracts.index'));
        $this->get(route('admin.service_contracts.index'))->assertOk()->assertSee($c->number);
        $html = (string) $this->get(route('admin.service_contracts.show', $c->number))->assertOk()->getContent();
        $this->assertStringNotContainsString('কলেজ রোড', $html);
        $this->assertStringNotContainsString('1755667788', $html);
        $this->get(route('admin.service_providers.show', $this->cool))->assertOk()->assertSee($c->planName());
        $this->post(route('admin.service_plans.stop', $c->service_plan_id), ['reason' => 'দাম পরিষ্কার নয়'])->assertSessionHas('success');
        $this->assertNull(Plans::find((string) $c->service_plan_id));
        $this->asProvider();
        $this->get(route('panel.service_plans.index'))->assertOk()->assertSee('দাম পরিষ্কার নয়');
        $this->put(route('panel.service_plans.update', $c->service_plan_id), $this->form())->assertSessionHasErrors('state');
        $this->signInAdmin(['operations']);
        $this->post(route('admin.service_plans.let_go', $c->service_plan_id))->assertSessionHas('success');
        $this->assertSame('off', ServicePlan::query()->withoutGlobalScope('business')->find($c->service_plan_id)->state);
    }

    public function test_every_page_in_both_languages(): void
    {
        $plan = $this->package();
        $names = ['কুল কেয়ার', 'ঠান্ডা ঘর', 'এসির সারা বছরের দেখাশোনা', 'ফিল্টার ধোয়া', 'পানির লাইন পরিষ্কার', 'গ্যাস, পার্টস', 'বসার ঘর, দেড় টন', 'মো. করিম উদ্দিন', 'বাড়ি ১২, কলেজ রোড, ৩ তলা', 'সাভার', 'এলাকা ছেড়ে যাচ্ছি', 'সময় নেই এখন', 'সেবা test-ac-wash', 'পরীক্ষার এসি', '১ টন', 'মো. করিম', 'করিম', ...array_map(fn ($s) => Slots::label($s), Slots::all())];
        $done = $this->running($plan);
        $this->asProvider();
        $this->post(route('panel.service_contracts.take', $done->number), ['amount' => '1500', 'method' => 'cash', 'taken_on' => '2026-12-27', 'form_key' => (string) Str::uuid()]);
        $this->doneVisit($this->visitOf($done));
        Contracts::end((string) $done->getKey(), 'provider', 'এলাকা ছেড়ে যাচ্ছি', $this->asProvider());
        $live = $this->running($plan);
        $this->visitOf($live, '2026-12-29');
        $no = $this->wanted($plan);
        Contracts::refuse((string) $no->business_id, $no->number, $this->asProvider(), 'সময় নেই এখন');
        $asked = $this->wanted($plan);
        // One that can be renewed.
        $old = $this->running($plan);
        $old->forceFill(['ends_on' => '2027-01-10'])->save();
        $again = $this->running($plan);
        $again->forceFill(['ends_on' => '2027-01-10'])->save();
        $renewal = Contracts::renew($this->buyer, $again->number, 200000, (string) Str::uuid());

        foreach (['bn', 'en'] as $locale) {
            app()->setLocale($locale);
            $names = [...$names, ...array_map(fn ($s) => Slots::label($s), Slots::all())];
            $this->asBuyer();
            $walk = $this->walkPages([route('account.service_contracts.index'), route('services.plan', $plan->getKey()), route('services.show', $this->item->slug), ...array_map(fn ($c) => route('account.service_contracts.show', $c->number), [$done, $live, $no, $asked, $old, $again, $renewal])], '#^/(account/service_contracts|services/plans)#', $locale, $names, 60);
            $this->assertSame([], $walk['faults'], $locale);
            $this->assertGreaterThan(8, $walk['pages']);
            $this->asProvider();
            $walk = $this->walkPages([route('panel.service_plans.index'), route('panel.service_plans.edit', $plan), ...array_map(fn ($c) => route('panel.service_contracts.show', $c->number), [$done, $live, $no, $asked, $old, $renewal]), ...array_map(fn ($t) => route('panel.service_contracts.index', ['show' => $t]), ['asked', 'due', 'late', 'ending', 'owed', 'back', 'all'])], '#^/panel/service_(plans|contracts)#', $locale, $names, 45);
            $this->assertSame([], $walk['faults'], $locale);
            $this->signInAdmin();
            $walk = $this->walkPages([route('admin.service_contracts.index'), route('admin.service_contracts.show', $done->number)], '#^/admin/service_contracts#', $locale, $names, 12);
            $this->assertSame([], $walk['faults'], $locale);
        }
    }
}
