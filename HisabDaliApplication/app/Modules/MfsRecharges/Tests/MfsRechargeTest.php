<?php

namespace App\Modules\MfsRecharges\Tests;

use App\Models\AuditLog;
use App\Models\Business;
use App\Models\BusinessModule;
use App\Modules\MfsCommissions\Support\RateBook;
use App\Modules\MfsCommissions\Tests\AgentSetup;
use App\Modules\MfsDays\Models\MfsDay;
use App\Modules\MfsEntries\Models\MfsEntry;
use App\Modules\MfsFloats\Support\Drawer;
use App\Modules\MfsFloats\Support\MfsException;
use App\Modules\MfsRecharges\Models\RechargeLoad;
use App\Modules\MfsRecharges\Support\Loads;
use App\Modules\MfsRecharges\Support\RechargeReport;
use App\Modules\Vouchers\Support\Vouchers;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Tests\TestCase;

/** M65.04 Recharge sold and balance bought: the pages and the books. Added by hand (batch 39). */
class MfsRechargeTest extends TestCase
{
    use AgentSetup;
    use RefreshDatabase;

    /** @param array<string, mixed> $more @return array<string, mixed> */
    private function sale(array $more = []): array
    {
        return $more + ['float_id' => (string) $this->gp->getKey(), 'amount' => '১০০', 'form_key' => (string) Str::uuid()];
    }

    /** @param array<string, mixed> $more @return array<string, mixed> */
    private function purchase(array $more = []): array
    {
        return $more + ['float_id' => (string) $this->gp->getKey(), 'account_id' => (string) $this->bkash->account_id, 'paid' => '১,০০০', 'got' => '১০২৭.৫০', 'day' => '২০২৬-১২-২৯', 'form_key' => (string) Str::uuid()];
    }

    private function sold(): int
    {
        return MfsEntry::query()->withoutGlobalScopes()->whereNull('undone_at')->count();
    }

    public function test_a_recharge_is_sold_at_the_counter_in_bangla_digits_once_for_a_form(): void
    {
        $this->rate($this->gp, 'recharge', 27500, 'at_once');
        $this->clean($this->get(route('panel.mfs_recharges.index')))->assertSee('জিপি লোড')->assertDontSee('বিকাশ এজেন্ট</span>', false);
        $form = $this->sale();
        $cash = $this->balance('1010');
        $this->post(route('panel.mfs_recharges.store'), $form)->assertSessionHasNoErrors()->assertRedirect(route('panel.mfs_recharges.index', ['company' => $this->gp->getKey()]));
        $this->post(route('panel.mfs_recharges.store'), $form)->assertSessionHasNoErrors();
        $this->assertSame(1, $this->sold());
        $this->assertSame($cash + 100_00, $this->balance('1010'));
        $this->assertSame(4900_00 + 2_75, $this->inFloat($this->gp));
        $this->assertSame(2_75, -$this->balance('4994'));

        // A button with a sum instead of typing it; what is typed comes first.
        $this->post(route('panel.mfs_recharges.store'), $this->sale(['amount' => '', 'chip' => '50']))->assertSessionHasNoErrors();
        $this->post(route('panel.mfs_recharges.store'), $this->sale(['amount' => '30', 'chip' => '50']))->assertSessionHasNoErrors();
        $this->assertSame([100_00, 30_00, 50_00], MfsEntry::query()->withoutGlobalScopes()->pluck('amount_paisa')->sortBy(fn ($n) => [100_00 => 0, 30_00 => 1, 50_00 => 2][$n])->values()->all());
        $this->clean($this->get(route('panel.mfs_recharges.index', ['company' => $this->gp->getKey()])))->assertSee('৳১৮০')->assertSee(__('mfs_recharges.today.earned', ['sum' => '৳৪.৯৪']));
    }

    public function test_a_pack_at_another_price_brings_the_difference(): void
    {
        $this->post(route('panel.mfs_recharges.store'), $this->sale(['amount' => '৪৮', 'taken' => '৫০']))->assertSessionHasNoErrors();
        $this->assertSame(4952_00, $this->inFloat($this->gp));
        $this->assertSame(2_00, -$this->balance('4994'));
        $this->post(route('panel.mfs_recharges.store'), $this->sale(['amount' => '50', 'taken' => '48']))->assertSessionHasErrors('taken');
        $this->assertSame(1, $this->sold());
    }

    public function test_the_total_of_a_day(): void
    {
        $this->clean($this->get(route('panel.mfs_recharges.index', ['total' => 1])))->assertSee(__('mfs_recharges.fields.n'));
        $this->post(route('panel.mfs_recharges.store'), $this->sale(['total' => '1', 'amount' => '২৫০০', 'day' => '২০২৬-১২-২৮']))->assertSessionHasErrors('n');
        $this->post(route('panel.mfs_recharges.store'), $this->sale(['total' => '1', 'amount' => '২৫০০', 'n' => '৪০', 'day' => '২০২৬-১২-২৮']))->assertSessionHasNoErrors();
        $row = MfsEntry::query()->withoutGlobalScopes()->sole();
        $this->assertSame([40, 2500_00, '2026-12-28'], [$row->n, $row->amount_paisa, $row->day->toDateString()]);
    }

    public function test_out_of_the_float_of_an_agent_only_where_he_said_so(): void
    {
        $this->post(route('panel.mfs_recharges.store'), $this->sale(['float_id' => (string) $this->bkash->getKey()]))->assertSessionHasErrors('float_id');
        $this->post(route('panel.mfs_commission_rates.rule', $this->bkash->getKey()), ['way' => 'none', 'sells_recharge' => '1'])->assertSessionHasNoErrors();
        $this->post(route('panel.mfs_recharges.store'), $this->sale(['float_id' => (string) $this->bkash->getKey()]))->assertSessionHasNoErrors();
        $this->assertSame(19900_00, $this->inFloat($this->bkash));
        RateBook::agree($this->shop, (string) $this->bkash->getKey(), null, false);
        $this->post(route('panel.mfs_recharges.store'), $this->sale(['float_id' => (string) $this->bkash->getKey()]))->assertSessionHasErrors('float_id');
    }

    public function test_balance_is_bought_and_what_came_on_top_is_commission(): void
    {
        $this->clean($this->get(route('panel.mfs_recharges.loads')));
        $form = $this->purchase();
        $this->post(route('panel.mfs_recharges.loads.store'), $form)->assertSessionHasNoErrors();
        $this->post(route('panel.mfs_recharges.loads.store'), $form)->assertSessionHasNoErrors();
        $load = RechargeLoad::query()->withoutGlobalScopes()->sole();
        $this->assertSame([19000_00, 6027_50, 27_50], [$this->inFloat($this->bkash), $this->inFloat($this->gp), -$this->balance('4994')]);
        $this->clean($this->get(route('panel.mfs_recharges.loads')))->assertSee('৳২৭.৫০');

        $this->post(route('panel.mfs_recharges.loads.store'), $this->purchase(['got' => '999']))->assertSessionHasErrors('got');
        $this->post(route('panel.mfs_recharges.loads.store'), $this->purchase(['account_id' => (string) $this->gp->account_id]))->assertSessionHasErrors('account_id');
        $this->post(route('panel.mfs_recharges.loads.store'), $this->purchase(['float_id' => (string) $this->bkash->getKey()]))->assertSessionHasErrors('float_id');

        // More than he has: said first, written when he says so.
        $much = $this->purchase(['paid' => '30000', 'got' => '30000']);
        $this->post(route('panel.mfs_recharges.loads.store'), $much)->assertSessionHas('mfs_below');
        $this->assertSame(1, RechargeLoad::query()->withoutGlobalScopes()->count());
        $this->post(route('panel.mfs_recharges.loads.store'), $much + ['sure' => '1'])->assertSessionHasNoErrors()->assertSessionMissing('mfs_below');
        $this->assertSame(-11000_00, $this->inFloat($this->bkash));

        $this->post(route('panel.mfs_recharges.loads.undo', $load))->assertSessionHasNoErrors();
        $this->assertFalse($load->fresh()->stands());
        $this->assertSame(0, $this->balance('4994'));
        $this->post(route('panel.mfs_recharges.loads.undo', $load)); // twice changes nothing
        $this->assertSame(35000_00, $this->inFloat($this->gp));
    }

    public function test_the_balance_of_a_day_that_is_matched_is_not_changed(): void
    {
        $day = new MfsDay;
        $day->forceFill(['business_id' => $this->shop->getKey(), 'day' => '2026-12-28', 'state' => 'closed', 'closed_at' => now(), 'created_by' => $this->by, 'form_key' => (string) Str::uuid()])->save();

        try {
            Loads::write($this->shop, ['float_id' => (string) $this->gp->getKey(), 'account_id' => (string) Drawer::of($this->shop)->account_id, 'paid_paisa' => 100_00, 'got_paisa' => 100_00, 'day' => '2026-12-28', 'key' => (string) Str::uuid()], $this->by);
            $this->fail('written on a matched day');
        } catch (MfsException $e) {
            $this->assertSame(['day_closed', 'day'], [$e->reason, $e->field]);
        }

        $this->post(route('panel.mfs_recharges.loads.store'), $this->purchase())->assertSessionHasNoErrors(); // today is open
        $day->forceFill(['day' => '2026-12-29'])->save();
        $this->clean($this->get(route('panel.mfs_recharges.index')))->assertSee(__('mfs_entries.today_closed'))->assertDontSee('name="amount"', false);
        $this->post(route('panel.mfs_recharges.store'), $this->sale())->assertSessionHasErrors('day');
    }

    public function test_the_report_agrees_with_the_books_and_follows_what_is_taken_back(): void
    {
        $this->rate($this->gp, 'recharge', 27500, 'at_once');
        $this->entry($this->gp, 'recharge', 100_00);
        $this->entry($this->gp, 'recharge', 480_00, 10, ['taken' => 500_00, 'day' => '2026-12-28']);
        $this->entry($this->bkash, 'in', 1000_00);
        $this->post(route('panel.mfs_recharges.loads.store'), $this->purchase())->assertSessionHasNoErrors();
        $sums = RechargeReport::report($this->shop, '2026-12-01', '2026-12-29', 'company')['sums'];
        $this->assertSame(['n' => 11, 'amount' => 580_00, 'taken' => 600_00, 'paid' => 1000_00, 'got' => 1027_50, 'earned' => 2_75 + 13_20 + 20_00 + 27_50], $sums);
        $this->assertSame($sums['earned'], -$this->balance('4994'));
        $days = RechargeReport::report($this->shop, '2026-12-01', '2026-12-29', 'day')['rows'];
        $this->assertSame(['2026-12-29', '2026-12-28'], array_column($days, 'key'));
        Vouchers::reverse(RechargeLoad::query()->withoutGlobalScopes()->sole()->voucher, 'অন্য পাতা থেকে বাতিল', $this->by);
        $this->assertSame(0, RechargeReport::report($this->shop, '2026-12-01', '2026-12-29', 'company')['sums']['got']);

        foreach (['company', 'day'] as $by) {
            $this->clean($this->get(route('panel.mfs_recharges.report', ['by' => $by])))->assertSee(__('mfs_recharges.report.cols.earned'));
        }

        foreach (['csv', 'xlsx', 'pdf'] as $format) {
            $this->get(route('panel.mfs_recharges.report', ['export' => $format]))->assertOk();
        }
    }

    public function test_who_may_do_what(): void
    {
        $theirs = $this->entry($this->gp, 'recharge', 700_00);
        $this->only(['commerce.mfs_agent.entry.create']);
        $page = $this->clean($this->get(route('panel.mfs_recharges.index')));
        $page->assertDontSee('৪,৩০০')->assertDontSee('৳৭০০')->assertDontSee(__('mfs_recharges.today.earned_help'));
        $this->post(route('panel.mfs_recharges.store'), $this->sale(['amount' => '20']))->assertSessionHasNoErrors();
        $own = MfsEntry::query()->withoutGlobalScopes()->where('amount_paisa', 20_00)->sole();
        $this->post(route('panel.mfs_recharges.undo', $theirs))->assertSessionHasErrors('form');
        $this->assertTrue($theirs->fresh()->stands());
        $this->get(route('panel.mfs_recharges.index'))->assertSee(route('panel.mfs_recharges.undo', $own));
        $this->post(route('panel.mfs_recharges.undo', $own))->assertSessionHasNoErrors();
        $this->assertFalse($own->fresh()->stands());
        $this->post(route('panel.mfs_recharges.store'), $this->sale(['amount' => '20']))->assertSessionHasNoErrors();
        Carbon::setTestNow(now()->addMinutes(20));
        $this->post(route('panel.mfs_recharges.undo', MfsEntry::query()->withoutGlobalScopes()->whereNull('undone_at')->where('amount_paisa', 20_00)->sole()))->assertSessionHasErrors('form');
        $this->get(route('panel.mfs_recharges.report'))->assertForbidden();
        $this->post(route('panel.mfs_recharges.loads.store'), $this->purchase())->assertSessionHasNoErrors();
        $this->post(route('panel.mfs_recharges.loads.undo', RechargeLoad::query()->withoutGlobalScopes()->sole()))->assertForbidden();

        $this->only(['commerce.mfs_agent.float.view']);
        $this->get(route('panel.mfs_recharges.index'))->assertForbidden();
        $this->clean($this->get(route('panel.mfs_recharges.report')))->assertDontSee(__('mfs_recharges.report.help'))->assertDontSee('>'.__('mfs_recharges.report.cols.earned').'<', false);
    }

    public function test_another_business_and_nothing_of_a_customer(): void
    {
        $load = Loads::write($this->shop, ['float_id' => (string) $this->gp->getKey(), 'account_id' => (string) $this->bkash->account_id, 'paid_paisa' => 100_00, 'got_paisa' => 100_00, 'day' => '2026-12-29', 'key' => (string) Str::uuid()], $this->by);
        $mine = $this->entry($this->gp, 'recharge', 100_00);

        foreach (['recharge_loads', 'mfs_commissions', 'mfs_entries'] as $table) {
            $this->assertSame([], array_values(array_filter(Schema::getColumnListing($table), fn (string $c) => (bool) preg_match('/mobile|phone|name|party|note|word|number/', $c))));
        }

        // A number that is sent all the same is kept nowhere.
        $this->post(route('panel.mfs_recharges.store'), $this->sale(['mobile' => '01712345678', 'note' => '01712345678']))->assertSessionHasNoErrors();
        $this->assertStringNotContainsString('1712345678', AuditLog::query()->withoutGlobalScopes()->get()->toJson().MfsEntry::query()->withoutGlobalScopes()->with('voucher')->get()->toJson());

        $this->signInOwner('mfs_agent');
        BusinessModule::query()->withoutGlobalScopes()->updateOrCreate(['business_id' => Business::query()->latest('created_at')->latest('id')->value('id'), 'module' => 'M65'], ['enabled' => true]);
        $this->freshAccess();
        $this->post(route('panel.mfs_recharges.loads.undo', $load))->assertNotFound();
        $this->post(route('panel.mfs_recharges.undo', $mine->getKey()))->assertNotFound();
        $this->post(route('panel.mfs_recharges.store'), $this->sale())->assertSessionHasErrors('float_id');
    }

    public function test_the_pages_in_english(): void
    {
        $this->entry($this->gp, 'recharge', 100_00, 3);
        $this->owner->forceFill(['locale' => 'en'])->save();
        $this->withSession(['locale' => 'en']);

        foreach (['index', 'loads', 'report'] as $page) {
            $this->clean($this->get(route('panel.mfs_recharges.'.$page)))->assertSee('echarge')->assertDontSee('রিচার্জ');
        }
    }

    public function test_a_form_of_before_with_another_sum_is_said_and_not_swallowed(): void
    {
        $form = $this->purchase();
        $this->post(route('panel.mfs_recharges.loads.store'), $form)->assertSessionHasNoErrors();
        $page = route('panel.mfs_recharges.loads');
        $again = ['paid' => '2000', 'got' => '2055'] + $form;
        $this->from($page)->post(route('panel.mfs_recharges.loads.store'), $again)->assertRedirect($page)->assertSessionHasErrors('form_key');
        // The page has a new key then, so that pressing again writes it.
        $this->from($page)->followingRedirects()->post(route('panel.mfs_recharges.loads.store'), $again)->assertOk()->assertSee(__('mfs_entries.errors.form_used'))->assertDontSee($form['form_key']);
        $this->followRedirects = false;

        $fill = ['from' => (string) $this->bkash->account_id, 'to' => (string) $this->nagad->account_id, 'amount' => '500', 'form_key' => (string) Str::uuid()];
        $this->post(route('panel.mfs_floats.fill.store'), $fill)->assertSessionHasNoErrors();
        $this->post(route('panel.mfs_floats.fill.store'), $fill)->assertSessionHasNoErrors();
        $this->post(route('panel.mfs_floats.fill.store'), ['amount' => '700'] + $fill)->assertSessionHasErrors('form_key');
        $this->assertSame([18500_00, 20500_00], [$this->inFloat($this->bkash), $this->inFloat($this->nagad)]);
    }
}
