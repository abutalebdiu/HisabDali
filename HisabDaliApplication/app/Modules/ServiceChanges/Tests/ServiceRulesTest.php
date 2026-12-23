<?php

namespace App\Modules\ServiceChanges\Tests;

use App\Modules\AccountSecurity\Support\CodeSms;
use App\Modules\Commission\Support\CommissionSettings;
use App\Modules\ServiceCatalog\Models\ServiceCategory;
use App\Modules\ServiceCatalog\Support\ServiceSettings;
use App\Modules\ServiceCatalog\Support\ServiceTerms;
use App\Modules\ServiceChanges\Support\FeeExample;
use App\Modules\ServiceProviders\Tests\ProviderTestSetup;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/** M81.14 The admin's rules about money, cancelling, codes and joining; the example; kinds with rules of their own; and the public page that says what holds. Added by hand (batch 23). */
class ServiceRulesTest extends TestCase
{
    use ProviderTestSetup, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        ServiceSettings::fake(null);
    }

    protected function tearDown(): void
    {
        ServiceSettings::fake(null);
        CommissionSettings::fake(null);
        CodeSms::$fakeMode = null;
        parent::tearDown();
    }

    /** The form as it stands, as a browser sends it. @param array<string, mixed> $over */
    private function save(array $over = []): TestResponse
    {
        $now = ServiceSettings::all();
        $form = array_intersect_key($now, ServiceSettings::RANGES + ServiceSettings::CHOICES) + ['slots' => implode("\n", $now['slots']), 'commission_percent' => $now['commission_percent']];
        foreach (ServiceSettings::MONEY as $field => $key) {
            $form[$field] = $now[$key] === null ? '' : (string) ($now[$key] / 100);
        }
        foreach (ServiceSettings::SWITCHES as $key) {
            $now[$key] && $form[$key] = '1';
        }

        return $this->put(route('admin.services.settings.save'), array_filter($over + $form, fn ($v) => $v !== null));
    }

    private function get81(string $key): mixed
    {
        ServiceSettings::fake(null);

        return ServiceSettings::get($key);
    }

    public function test_what_costs_somebody_money_starts_off_and_needs_a_number(): void
    {
        foreach (['commission_on', 'buyer_fee_on', 'job_fee_on', 'monthly_fee_on', 'cancel_fee_on', 'online_on', ...ServiceSettings::SMS] as $key) {
            $this->assertSame(0, ServiceSettings::get($key), $key);
        }
        $this->signInAdmin(['super']);
        $on = array_fill_keys([...array_keys(ServiceSettings::FEES), 'commission_on'], '1');
        $this->save($on)->assertSessionHasErrors(array_keys($on));
        $this->save($on + ['buyer_fee' => '0', 'job_fee' => '০', 'monthly_fee' => '0.00', 'cancel_fee' => 'x', 'commission_percent' => '0'])->assertSessionHasErrors(array_keys($on));
        $this->assertSame(0, $this->get81('commission_on'));

        $this->save($on + ['buyer_fee' => '২০', 'job_fee' => '১৫.৫০', 'monthly_fee' => '2,000', 'cancel_fee' => '১০০', 'commission_percent' => '১২.৫', 'commission_base' => 'all', 'cancel_free_hours' => '৪', 'police_rule' => 'required'])->assertSessionHasNoErrors();
        $this->assertSame([1, 2000, 1550, 200000, 10000, 12.5, 'all', 4, 'required'], [$this->get81('commission_on'), ServiceSettings::get('buyer_fee_paisa'), ServiceSettings::get('job_fee_paisa'), ServiceSettings::get('monthly_fee_paisa'), ServiceSettings::get('cancel_paisa'),
            ServiceSettings::get('commission_percent'), ServiceSettings::get('commission_base'), ServiceSettings::get('cancel_free_hours'), ServiceSettings::get('police_rule')]);
        // Off again: the numbers stay for the next time.
        $this->save(array_fill_keys(array_keys($on), null))->assertSessionHasNoErrors();
        $this->assertSame([0, 0, 2000], [$this->get81('buyer_fee_on'), ServiceSettings::get('commission_on'), ServiceSettings::get('buyer_fee_paisa')]);
        $log = DB::table('audit_logs')->where('event', 'platform.service.settings.updated')->orderBy('created_at')->first();
        $this->assertStringContainsString('commission_percent', (string) $log->changes);
        $this->get(route('admin.services.settings'))->assertOk()->assertSee('১২.৫');
    }

    public function test_numbers_and_words_that_make_no_sense_are_refused(): void
    {
        $this->signInAdmin(['super']);
        foreach (['commission_percent' => '51', 'buyer_fee' => '100001', 'cancel_fee' => '-5', 'cancel_free_hours' => '169', 'moves_max' => '11', 'moves_hours' => 'দুই', 'code_tries' => '2', 'complaint_hours' => '0', 'police_rule' => 'maybe', 'commission_base' => ''] as $key => $wrong) {
            $this->save([$key => $wrong])->assertSessionHasErrors($key);
        }
        // No gateway to pay online with, no SMS without one.
        CodeSms::$fakeMode = 'off';
        $this->save(['online_on' => '1', 'sms_bill' => '1', 'sms_moved' => '1'])->assertSessionHasErrors(['online_on', 'sms_bill', 'sms_moved']);
        $this->get(route('admin.services.settings'))->assertOk()->assertSee(__('service_settings.errors.no_online'));
    }

    public function test_the_example_is_reckoned_and_can_be_tried_without_saving(): void
    {
        CommissionSettings::fake(['vat_percent' => '15']);
        $this->assertSame([10000, 1500, 0, 11500, 150000, 138500, false], array_values(array_intersect_key($e = FeeExample::of([]), array_flip(['commission', 'vat', 'job_fee', 'ours', 'buyer', 'keeps']))) + [6 => $e['real']]);
        $all = FeeExample::of(['commission_on' => 1, 'commission_percent' => 12.5, 'commission_base' => 'all', 'job_fee_on' => 1, 'job_fee_paisa' => 1000, 'buyer_fee_on' => 1, 'buyer_fee_paisa' => 2000, 'monthly_fee_on' => 1, 'monthly_fee_paisa' => 5]);
        $this->assertSame([18750, 2813, 1000, 2000, 24563, 152000, 127437], [$all['commission'], $all['vat'], $all['job_fee'], $all['buyer_fee'], $all['ours'], $all['buyer'], $all['keeps']]);
        $this->assertSame($all['buyer'], $all['ours'] + $all['keeps']);

        $this->signInAdmin(['super']);
        $page = route('admin.services.settings');
        $this->get($page)->assertOk()->assertSee(__('service_settings.example.off', ['percent' => '১০']));
        $tried = $this->followingRedirects()->save(['commission_on' => '1', 'commission_percent' => '২০', 'commission_base' => 'all', 'try' => '1'])->assertOk()
            ->assertSee(__('service_settings.example.tried', ['percent' => '২০']))->assertSee('৳৩০০.০০');
        $this->assertMatchesRegularExpression('/name="commission_on" value="1"\s+checked/', (string) $tried->getContent());
        $this->assertSame([0, null], [$this->get81('commission_on'), ServiceSettings::get('commission_percent')]);
        $this->assertSame(0, DB::table('audit_logs')->where('event', 'platform.service.settings.updated')->count());
    }

    public function test_a_kind_has_rules_of_its_own(): void
    {
        $this->signInAdmin(['super']);
        $item = $this->serviceItem();
        $kind = $item->category;
        $form = ['name_bn' => 'এসি', 'name_en' => 'AC', 'position' => '1', 'is_active' => '1'];
        $url = route('admin.service_categories.update', $kind);
        $this->put($url, $form + ['commission_percent' => '৫১'])->assertSessionHasErrors('commission_percent');
        $this->put($url, $form + ['police_rule' => 'no'])->assertSessionHasErrors('police_rule');
        $this->put($url, $form + ['commission_percent' => '৭.২৫', 'police_rule' => 'required'])->assertSessionHasNoErrors();
        $this->assertSame([725, true], [$kind->refresh()->commission_bp, $kind->police_required]);
        $this->get(route('admin.services.settings'))->assertOk()->assertSee('৭.২৫%')->assertSee(__('service_categories.options.police_rule.required'));
        $this->get(route('admin.service_categories.show', $kind))->assertOk()->assertSee('৭.২৫%');

        // The percent of a kind is enough for the switch; other kinds pay nothing then.
        $this->save(['commission_on' => '1'])->assertSessionHasNoErrors();
        $other = $this->serviceItem('other', kind: 'test-tv');
        $this->assertSame([725, 0], [ServiceTerms::now($item->load('category'))['commission_bp'], ServiceTerms::now($other)['commission_bp']]);
        $this->save(['commission_on' => '1', 'commission_percent' => '10'])->assertSessionHasNoErrors();
        $this->assertSame([725, 1000], [ServiceTerms::now($item)['commission_bp'], ServiceTerms::now($other)['commission_bp']]);
        // 0 = none for this kind; empty = as the settings.
        $this->put($url, $form + ['commission_percent' => '0', 'police_rule' => 'optional'])->assertSessionHasNoErrors();
        $this->assertSame([0, false, 0], [$kind->refresh()->commission_bp, $kind->police_required, ServiceTerms::now($item->load('category'))['commission_bp']]);
        $this->put($url, $form + ['commission_percent' => '', 'police_rule' => ''])->assertSessionHasNoErrors();
        $this->assertSame([null, null], [$kind->refresh()->commission_bp, $kind->police_required]);
    }

    public function test_who_may_and_every_word_in_english(): void
    {
        $this->serviceItem();
        $url = route('admin.services.settings');
        $this->signInAdmin(['support']);
        $this->get($url)->assertOk()->assertSee(__('service_settings.only'))->assertDontSee('name="try"', false);
        $this->put(route('admin.services.settings.save'), ['try' => '1'])->assertForbidden();
        $this->signInAdmin(['super']);
        foreach ([$url, route('admin.service_categories.edit', ServiceCategory::query()->firstOrFail())] as $page) {
            $html = (string) $this->withSession(['locale' => 'en'])->get($page)->assertOk()->getContent();
            $this->assertDoesNotMatchRegularExpression('/(service_settings|service_categories|service_catalog)\.[a-z_]+/', (string) preg_replace('/(name|href|action|id|for|class)="[^"]*"/', '', $html), $page);
        }
        // Batch 24 (M81.12) brought the rules of ratings, on the same page.
        $this->get($url)->assertSee('name="rating_least"', false)->assertSee('name="calloff_free"', false);
    }

    public function test_the_public_page_says_what_holds_now(): void
    {
        $url = route('services.policy');
        ServiceSettings::fake([]);
        $this->get($url)->assertOk()->assertSee(__('service_policy.cancelling.free'))->assertSee(__('service_policy.price.no_fee'))->assertSee(__('service_policy.work.code_start'))->assertSee('সর্বোচ্চ ২ বার, কাজের সময়ের ২ ঘণ্টা আগে পর্যন্ত')->assertSee(__('service_policy.price.visit_on_top'))
            ->assertSee(__('service_policy.paying.direct'))->assertDontSee(__('service_policy.paying.commission'))->assertDontSee(__('service_policy.cancelling.owed'))->assertDontSee('service_policy.');
        ServiceSettings::fake(['cancel_fee_on' => 1, 'cancel_paisa' => 10000, 'cancel_free_hours' => 3, 'buyer_fee_on' => 1, 'buyer_fee_paisa' => 2000, 'commission_on' => 1, 'codes_on' => 0, 'moves_max' => 0, 'visit_in_quote' => 1, 'police_rule' => 'required', 'complaint_hours' => 24]);
        $this->get($url)->assertOk()->assertSee('৩ ঘণ্টা আগে পর্যন্ত বাতিল ফ্রি। তারপর ৳১০০.০০ লাগে')->assertSee('ফি ৳২০.০০ যোগ হয়')->assertSee(__('service_policy.paying.commission'))->assertSee(__('service_policy.moving.off'))->assertSee(__('service_policy.work.no_code'))
            ->assertSee(__('service_policy.price.visit_out'))->assertSee(__('service_policy.who.police_needed'))->assertSee('২৪ ঘণ্টার মধ্যে')->assertDontSee(__('service_policy.cancelling.free'))->assertDontSee(__('service_policy.price.no_fee'));
        $this->withSession(['locale' => 'en'])->get($url)->assertOk()->assertSee('After that it costs ৳100.00')->assertDontSee('service_policy.');
    }
}
