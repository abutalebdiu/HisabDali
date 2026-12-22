<?php

namespace App\Modules\Billing\Tests;

use App\Models\AuditLog;
use App\Modules\Billing\Models\BillingPriceRule;
use App\Modules\Billing\Support\FeeSettings;
use App\Modules\Billing\Support\Prices;
use App\Modules\BusinessTypes\Database\Seeders\BusinessTypeSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

/**
 * M32.11 Price rules (/admin/billing/prices). Began as the generated CRUD
 * test and was rewritten by hand, because a rule is never deleted and only
 * a coming one is edited. Not run yet (no vendor/ in the build box).
 */
class BillingPriceRuleCrudTest extends TestCase
{
    use RefreshDatabase;

    private const FARM = ['kind' => 'fee', 'business_type' => 'farm', 'price' => '99', 'starts_on' => '2027-02-01', 'note' => 'কৃষকের কম দাম'];

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(BusinessTypeSeeder::class);

        $this->withoutVite();
        Carbon::setTestNow(Carbon::parse('2027-01-10 09:00', 'Asia/Dhaka'));
        FeeSettings::fake(['enabled' => true]);
        Prices::flush();
        $this->signInAdmin(['super']);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        FeeSettings::flush();
        Prices::flush();
        parent::tearDown();
    }

    private function rule(array $changes = []): BillingPriceRule
    {
        $rule = BillingPriceRule::create($changes + ['kind' => 'fee', 'business_type' => 'farm', 'price_paisa' => 9900, 'starts_on' => '2027-02-01', 'note' => 'কৃষকের কম দাম']);
        Prices::flush();

        return $rule;
    }

    public function test_a_rule_is_saved_with_bangla_digits_shown_and_audited(): void
    {
        $this->get(route('admin.billing_price_rules.create'))->assertOk()->assertSee(__('billing_price_rules.fields.kind'));
        $this->post(route('admin.billing_price_rules.store'), ['price' => '৯৯.৫০', 'starts_on' => '২০২৭-০২-০১'] + self::FARM)->assertSessionHasNoErrors();

        $rule = BillingPriceRule::query()->sole();
        $this->assertSame(9950, $rule->price_paisa);
        $this->assertNull($rule->trial_days);
        $this->assertSame(BillingPriceRule::COMING, $rule->state());
        $this->get(route('admin.billing_price_rules.show', $rule))->assertOk()->assertSee('কৃষকের কম দাম');
        $this->get(route('admin.billing_price_rules.index', ['show' => 'coming']))->assertOk()->assertSee('কৃষকের কম দাম');
        $this->get(route('admin.billing_price_rules.index'))->assertOk()->assertDontSee('কৃষকের কম দাম');
        $this->assertSame(1, AuditLog::query()->where('event', 'platform.billing.price_rule.created')->count());
    }

    public function test_what_a_kind_needs_is_checked(): void
    {
        $send = fn (array $data) => $this->post(route('admin.billing_price_rules.store'), $data);

        $send([])->assertSessionHasErrors(['kind', 'starts_on', 'note']);
        // Without a type or a plan it would be the plan's own price.
        $send(['business_type' => ''] + self::FARM)->assertSessionHasErrors('business_type');
        $send(['kind' => 'module'] + self::FARM)->assertSessionHasErrors('module_key');
        $send(['kind' => 'trial'] + self::FARM)->assertSessionHasErrors('trial_days');
        $send(['starts_on' => '2027-01-09'] + self::FARM)->assertSessionHasErrors('starts_on');
        $send(['ends_on' => '2027-01-31'] + self::FARM)->assertSessionHasErrors('ends_on');
        $this->assertSame(0, BillingPriceRule::query()->count());

        // A trial rule keeps no price, whatever the form sent.
        $send(['kind' => 'trial', 'trial_days' => '৯০'] + self::FARM)->assertSessionHasNoErrors();
        $this->assertSame([90, null], [BillingPriceRule::query()->sole()->trial_days, BillingPriceRule::query()->sole()->price_paisa]);
    }

    public function test_two_rules_in_one_place_may_not_overlap(): void
    {
        $this->rule(['ends_on' => '2027-02-28']);

        $this->post(route('admin.billing_price_rules.store'), ['starts_on' => '2027-02-28'] + self::FARM)->assertSessionHasErrors('starts_on');
        $this->post(route('admin.billing_price_rules.store'), ['starts_on' => '2027-03-01'] + self::FARM)->assertSessionHasNoErrors();
    }

    public function test_a_dearer_price_needs_the_notice_and_a_cheaper_one_does_not(): void
    {
        $basic = ['business_type' => '', 'plan_key' => 'basic', 'starts_on' => '2027-01-12'] + self::FARM;

        $this->post(route('admin.billing_price_rules.store'), ['price' => '299'] + $basic)->assertSessionHasErrors('starts_on');
        $this->post(route('admin.billing_price_rules.store'), ['price' => '149'] + $basic)->assertSessionHasNoErrors();
        // Seven days from today is enough.
        $this->post(route('admin.billing_price_rules.store'), ['plan_key' => 'standard', 'price' => '499', 'starts_on' => '2027-01-17'] + $basic)->assertSessionHasNoErrors();
    }

    public function test_only_a_coming_rule_is_edited_or_taken_back(): void
    {
        $coming = $this->rule();
        $this->put(route('admin.billing_price_rules.update', $coming), ['price' => '৭৯'] + self::FARM)->assertSessionHasNoErrors();
        $this->assertSame(7900, $coming->refresh()->price_paisa);
        $this->patch(route('admin.billing_price_rules.cancel', $coming))->assertSessionHas('success');
        $this->assertSame('cancelled', $coming->refresh()->state());

        $running = $this->rule(['starts_on' => '2027-01-01']);
        $this->get(route('admin.billing_price_rules.edit', $running))->assertRedirect(route('admin.billing_price_rules.show', $running));
        $this->put(route('admin.billing_price_rules.update', $running), ['price' => '10', 'starts_on' => '2027-05-01'] + self::FARM)->assertSessionHas('error');
        $this->patch(route('admin.billing_price_rules.cancel', $running))->assertSessionHas('error');
        $this->assertSame([9900, null], [$running->refresh()->price_paisa, $running->cancelled_at]);
    }

    public function test_a_running_rule_gets_a_last_day_but_not_a_sudden_dearer_price(): void
    {
        $rule = $this->rule(['starts_on' => '2027-01-01']);

        // The day after, a farm would pay the plan's ৳199 again: seven days first.
        $this->patch(route('admin.billing_price_rules.end', $rule), ['last_day' => '2027-01-12', 'end_reason' => 'অফার শেষ'])->assertSessionHasErrors('last_day');
        $this->patch(route('admin.billing_price_rules.end', $rule), ['last_day' => '2027-01-16'])->assertSessionHasErrors('end_reason');
        $this->patch(route('admin.billing_price_rules.end', $rule), ['last_day' => '২০২৭-০১-১৬', 'end_reason' => 'অফার শেষ'])->assertSessionHasNoErrors();

        $this->assertSame('2027-01-16', $rule->refresh()->ends_on->toDateString());
        $this->assertSame('অফার শেষ', AuditLog::query()->where('event', 'platform.billing.price_rule.ended')->sole()->meta['reason']);
    }

    public function test_try_a_price_and_who_may_change(): void
    {
        $rule = $this->rule(['starts_on' => '2027-01-01']);
        $this->get(route('admin.billing_price_rules.index', ['type' => 'farm', 'plan' => 'basic', 'day' => '২০২৭-০১-১৫', 'nth' => '২']))
            ->assertOk()->assertSee('৳৯৯.০০')->assertSee('৳৮৯.১০');

        $this->signInAdmin(['operations']);
        $this->get(route('admin.billing_price_rules.show', $rule))->assertOk()->assertDontSee('name="last_day"', false);
        $this->post(route('admin.billing_price_rules.store'), self::FARM)->assertForbidden();
        $this->signInAdmin(['support']);
        $this->get(route('admin.billing_price_rules.index'))->assertForbidden();
    }
}
