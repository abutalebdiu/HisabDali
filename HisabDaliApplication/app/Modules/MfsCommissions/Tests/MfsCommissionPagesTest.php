<?php

namespace App\Modules\MfsCommissions\Tests;

use App\Models\AuditLog;
use App\Models\BusinessModule;
use App\Modules\DataExports\Support\ExportSets;
use App\Modules\Home\Tests\Ids;
use App\Modules\MfsCommissions\Database\Seeders\MfsCommissionDemo;
use App\Modules\MfsCommissions\Models\MfsCommission;
use App\Modules\MfsCommissions\Models\MfsCommissionRate;
use App\Modules\MfsCommissions\Models\MfsFloatRule;
use App\Modules\MfsRecharges\Database\Seeders\MfsRechargeDemo;
use App\Modules\MfsRecharges\Models\RechargeLoad;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Arr;
use Illuminate\Support\Str;
use Tests\TestCase;

/** M65.03 The pages of the commission: rates, what came later, the report; rights, Bangla digits, English, the demo. Added by hand (batch 39). */
class MfsCommissionPagesTest extends TestCase
{
    use AgentSetup;
    use RefreshDatabase;

    /** @param array<string, mixed> $more @return array<string, mixed> */
    private function rateForm(array $more = []): array
    {
        return $more + ['float_id' => (string) $this->bkash->getKey(), 'kind' => 'in', 'basis' => 'thousand', 'rate' => '৪.১০', 'starts_on' => '২০২৬-১২-০১', 'way' => 'at_once'];
    }

    /** @param array<string, mixed> $more @return array<string, mixed> */
    private function sumForm(array $more = []): array
    {
        return $more + ['float_id' => (string) $this->nagad->getKey(), 'account_id' => '', 'amount' => '১,২৫০.৭৫', 'from_on' => '২০২৬-১১-০১', 'to_on' => '২০২৬-১১-৩০', 'came_on' => '২০২৬-১২-২৯', 'form_key' => (string) Str::uuid()];
    }

    public function test_rates_are_written_in_bangla_digits_as_taka_or_percent(): void
    {
        $this->clean($this->get(route('panel.mfs_commission_rates.index')))->assertSee('বিকাশ এজেন্ট')->assertSee(__('mfs_commissions.rates.none'));
        $this->clean($this->get(route('panel.mfs_commission_rates.create', ['float' => $this->bkash->getKey(), 'kind' => 'out'])))->assertDontSee('value="4.10"', false);
        $this->post(route('panel.mfs_commission_rates.store'), $this->rateForm())->assertSessionHasNoErrors()->assertRedirect(route('panel.mfs_commission_rates.index'));
        $this->post(route('panel.mfs_commission_rates.store'), $this->rateForm(['kind' => 'out', 'basis' => 'percent', 'rate' => '০.৪১২৫']))->assertSessionHasNoErrors();
        $this->assertSame([4100, 4125], MfsCommissionRate::query()->withoutGlobalScopes()->orderBy('rate_ppm')->pluck('rate_ppm')->all());
        $this->assertSame('at_once', MfsFloatRule::query()->withoutGlobalScopes()->sole()->way);
        $this->clean($this->get(route('panel.mfs_commission_rates.index')))->assertSee('হাজারে ৳৪.১০')->assertSee('০.৪১২৫%');

        foreach ([['rate' => '4.105'], ['rate' => '201'], ['basis' => 'percent', 'rate' => '41'], ['rate' => ''], ['way' => ''], ['way' => ['later']], ['kind' => 'send']] as $wrong) {
            $this->post(route('panel.mfs_commission_rates.store'), $this->rateForm($wrong + ['starts_on' => '2026-12-05']))->assertSessionHasErrors(array_key_last($wrong));
        }

        $rate = MfsCommissionRate::query()->withoutGlobalScopes()->where('kind', 'in')->sole();
        $this->clean($this->get(route('panel.mfs_commission_rates.edit', $rate)));
        $this->put(route('panel.mfs_commission_rates.update', $rate), $this->rateForm(['rate' => '5', 'way' => 'later']))->assertSessionHasNoErrors();
        $this->assertSame([5000, 'later'], [$rate->fresh()->rate_ppm, MfsFloatRule::query()->withoutGlobalScopes()->sole()->way]);
        $this->delete(route('panel.mfs_commission_rates.destroy', $rate))->assertSessionHasNoErrors();
        $this->assertSame(1, MfsCommissionRate::query()->withoutGlobalScopes()->count());

        // The change log says which company and work, never how much.
        $log = AuditLog::query()->withoutGlobalScopes()->where('event', 'like', 'commerce.mfs_agent.commission.%')->get();
        $this->assertGreaterThanOrEqual(5, $log->count());
        $this->assertStringNotContainsString('4100', Ids::without($log->toJson()));
    }

    public function test_a_sum_that_came_later_is_written_seen_and_taken_back(): void
    {
        $this->clean($this->get(route('panel.mfs_commissions.create', ['float' => $this->nagad->getKey()])));
        $this->post(route('panel.mfs_commissions.store'), $this->sumForm())->assertSessionHasNoErrors()->assertRedirect(route('panel.mfs_commissions.index'));
        $row = MfsCommission::query()->withoutGlobalScopes()->sole();
        $this->assertSame([1250_75, 21250_75], [$row->amount_paisa, $this->inFloat($this->nagad)]);
        $this->post(route('panel.mfs_commissions.store'), $this->sumForm(['amount' => '10']))->assertSessionHasErrors('again');
        $this->post(route('panel.mfs_commissions.store'), $this->sumForm(['to_on' => '2026-10-01']))->assertSessionHasErrors('to_on');
        $this->clean($this->get(route('panel.mfs_commissions.index')))->assertSee('৳১,২৫০.৭৫')->assertSee(route('panel.expenses.index'));
        $this->post(route('panel.mfs_commissions.undo', $row))->assertSessionHasNoErrors();
        $this->assertSame([20000_00, 0], [$this->inFloat($this->nagad), $this->balance('4994')]);
        $this->clean($this->get(route('panel.mfs_commissions.index')))->assertSee(__('mfs_commissions.undo.undone'));
        $this->post(route('panel.mfs_commissions.store'), $this->sumForm(['amount' => '10']))->assertSessionHasNoErrors(); // the days are free again
    }

    public function test_the_report_prints_and_goes_to_excel(): void
    {
        $this->rate($this->bkash, 'in', 4100, 'at_once');
        $this->entry($this->bkash, 'in', 1000_00);
        $this->entry($this->bkash, 'out', 1000_00);

        foreach (['company', 'kind'] as $by) {
            $this->clean($this->get(route('panel.mfs_commissions.index', ['by' => $by])))->assertSee('৳৪.১০')->assertSee(__('mfs_commissions.report.unrated_n', ['n' => '১']));

            foreach (['csv', 'xlsx', 'pdf'] as $format) {
                $this->get(route('panel.mfs_commissions.index', ['by' => $by, 'export' => $format]))->assertOk();
            }
        }

        $this->clean($this->get(route('panel.mfs_commissions.index', ['by' => 'kind'])))->assertSee(__('mfs_commissions.report.unrated'));
    }

    public function test_who_may_see_and_who_may_write(): void
    {
        $rate = $this->rate($this->bkash, 'in', 4100, 'at_once');
        $this->only(['commerce.mfs_agent.commission.view']);
        $this->clean($this->get(route('panel.mfs_commissions.index')))->assertDontSee(route('panel.mfs_commissions.create'));
        $this->clean($this->get(route('panel.mfs_commission_rates.index')))->assertSee('হাজারে ৳৪.১০')->assertDontSee(route('panel.mfs_commission_rates.edit', $rate));

        foreach ([['get', 'mfs_commissions.create', []], ['post', 'mfs_commissions.store', []], ['get', 'mfs_commission_rates.create', []], ['post', 'mfs_commission_rates.store', []], ['get', 'mfs_commission_rates.edit', [$rate]], ['delete', 'mfs_commission_rates.destroy', [$rate]], ['post', 'mfs_commission_rates.rule', [$this->bkash]]] as [$how, $name, $with]) {
            $this->{$how}(route('panel.'.$name, $with))->assertForbidden();
        }

        $this->only(['commerce.mfs_agent.entry.create', 'commerce.mfs_agent.float.view']);
        $this->get(route('panel.mfs_commissions.index'))->assertForbidden();
        $this->get(route('panel.mfs_commission_rates.index'))->assertForbidden();
    }

    public function test_another_agent_reaches_nothing(): void
    {
        $rate = $this->rate($this->bkash, 'in', 4100, 'at_once');
        $this->post(route('panel.mfs_commissions.store'), $this->sumForm())->assertSessionHasNoErrors();
        $row = MfsCommission::query()->withoutGlobalScopes()->sole();
        ['business' => $other] = $this->signInOwner('mfs_agent');
        BusinessModule::query()->withoutGlobalScopes()->updateOrCreate(['business_id' => $other->getKey(), 'module' => 'M65'], ['enabled' => true]);
        $this->freshAccess();
        $this->clean($this->get(route('panel.mfs_commissions.index')))->assertDontSee('১,২৫০.৭৫');
        $this->clean($this->get(route('panel.mfs_commission_rates.index')))->assertDontSee('বিকাশ এজেন্ট');
        $this->post(route('panel.mfs_commissions.undo', $row))->assertNotFound();
        $this->get(route('panel.mfs_commission_rates.edit', $rate))->assertNotFound();
        $this->post(route('panel.mfs_commission_rates.rule', $this->bkash), ['way' => 'none'])->assertSessionHasErrors('float_id');
        $this->post(route('panel.mfs_commission_rates.store'), $this->rateForm(['starts_on' => '2026-12-09']))->assertSessionHasErrors('float_id');
        $this->assertSame('at_once', MfsFloatRule::query()->withoutGlobalScopes()->sole()->way);
    }

    public function test_the_pages_in_english(): void
    {
        $rate = $this->rate($this->bkash, 'in', 4100, 'at_once');
        $this->post(route('panel.mfs_commissions.store'), $this->sumForm())->assertSessionHasNoErrors();
        $this->get(route('panel.mfs_commissions.index')); // the green line of the form is in Bangla
        $this->owner->forceFill(['locale' => 'en'])->save();
        $this->withSession(['locale' => 'en']);

        foreach ([route('panel.mfs_commissions.index'), route('panel.mfs_commissions.index', ['by' => 'kind']), route('panel.mfs_commissions.create'), route('panel.mfs_commission_rates.index'), route('panel.mfs_commission_rates.create'), route('panel.mfs_commission_rates.edit', $rate)] as $url) {
            $this->clean($this->get($url))->assertSee('ommission')->assertDontSee('কমিশন');
        }

        foreach (['mfs_commissions', 'mfs_commission_rates', 'mfs_recharges'] as $file) {
            $keys = fn (string $lang) => array_keys(Arr::dot((array) trans($file, [], $lang)));
            $this->assertEqualsCanonicalizing($keys('bn'), $keys('en'), $file);
        }
    }

    public function test_what_is_kept_goes_with_his_own_copy(): void
    {
        MfsCommissionDemo::fill($this->shop, $this->by);
        MfsRechargeDemo::fill($this->shop, $this->by);
        $sets = collect(ExportSets::business($this->shop)['sets'] ?? ExportSets::business($this->shop))->keyBy('table');

        foreach (['mfs_commission_rates' => 4, 'mfs_float_rules' => 2, 'mfs_commissions' => 1, 'recharge_loads' => 1] as $table => $n) {
            $this->assertCount($n, $sets[$table]['query']->get(), $table);
        }
    }

    public function test_the_demo_is_filled_once(): void
    {
        foreach ([1, 2] as $run) {
            MfsCommissionDemo::fill($this->shop, $this->by);
            MfsRechargeDemo::fill($this->shop, $this->by);
        }

        $this->assertSame([4, 1, 1], [MfsCommissionRate::query()->withoutGlobalScopes()->count(), MfsCommission::query()->withoutGlobalScopes()->count(), RechargeLoad::query()->withoutGlobalScopes()->count()]);
        $this->clean($this->get(route('panel.mfs_commissions.index')));
        $this->clean($this->get(route('panel.mfs_recharges.index')));
    }
}
