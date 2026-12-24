<?php

namespace App\Modules\HomeSavings\Tests;

use App\Models\Voucher;
use App\Modules\Home\Tests\HomeSetup;
use App\Modules\HomeSavings\Models\HomeSaving;
use App\Modules\HomeSavings\Support\Savings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/** M52.03 The pages of savings. Takes the place of the test the generator made: the sums it looked for in columns are encrypted. Added by hand (batch 32). */
class SavingPagesTest extends TestCase
{
    use HomeSetup;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpHome();
    }

    private function complete(TestResponse $page): TestResponse
    {
        $page->assertOk();
        $this->assertDoesNotMatchRegularExpression('/(home_savings|operations|ui)\.[a-z_]+/', preg_replace('/(href|action|src|name|id|for|class)="[^"]*"/', '', (string) $page->getContent()), 'a word is missing');

        return $page;
    }

    /** @param array<string, mixed> $more */
    private function add(array $more = []): HomeSaving
    {
        $this->post(route('panel.home_savings.store'), $more + ['kind' => 'dps', 'name' => 'বেতনের DPS', 'place' => 'মেঘনা ব্যাংক', 'number' => '1234567890', 'instalment' => '২,০০০', 'pay_freq' => 'monthly', 'pay_from' => '2026-11-05',
            'from_on' => '2026-11-05', 'until_on' => '2031-11-05', 'form_key' => (string) Str::uuid()])->assertSessionHasNoErrors()->assertRedirect();

        return HomeSaving::query()->latest('created_at')->orderByDesc('id')->with('operation')->firstOrFail();
    }

    public function test_from_choosing_a_kind_to_the_first_instalment_in_one_press(): void
    {
        $this->complete($this->get(route('panel.home_savings.index')))->assertSee(__('home_savings.none'));
        $this->complete($this->get(route('panel.home_savings.create')))->assertSee(__('home_savings.kind_text.certificate'));
        $this->complete($this->get(route('panel.home_savings.create', ['kind' => 'goal'])))->assertDontSee('name="number"', false)->assertSee('name="target"', false);
        $this->complete($this->get(route('panel.home_savings.create', ['kind' => 'dps'])))->assertSee('name="number"', false);

        $saving = $this->add(['already' => '১০,০০০', 'first' => '৫০০.৫০', 'account_id' => $this->homeAccount('1010')]);
        $this->assertSame(['name' => 'বেতনের DPS', 'place' => 'মেঘনা ব্যাংক', 'number' => '1234567890', 'instalment_paisa' => 2000_00], $saving->content());
        $this->assertSame(10500_50, Savings::held($saving));

        $page = $this->complete($this->get(route('panel.home_savings.show', $saving)));
        $page->assertSee('••••7890')->assertDontSee('1234567890')->assertSee(__('home_savings.one_press', ['date' => '০৫-১২-২০২৬', 'sum' => '৳২,০০০.০০']));
        preg_match_all('/<input type="hidden" name="(form_key|amount|day|for_day|account_id)" value="([^"]*)"/', (string) $page->getContent(), $m);
        $press = array_combine($m[1], $m[2]);
        $this->post(route('panel.home_savings.pay.store', $saving), $press)->assertSessionHasNoErrors();
        $this->post(route('panel.home_savings.pay.store', $saving), $press)->assertSessionHasNoErrors();
        $this->assertSame(12500_50, Savings::held($saving));
        // November is still open, without a word of blame, and can be written with its day.
        $this->complete($this->get(route('panel.home_savings.show', $saving)))->assertSee(__('home_savings.not_written'))->assertDontSee('✓');
        $this->complete($this->get(route('panel.home_savings.pay', [$saving, 'for' => '2026-11-05'])))->assertSee('<option value="2026-11-05" selected', false);
        $this->complete($this->get(route('panel.home_savings.index')))->assertSee('৳১২,৫০০.৫০');
    }

    public function test_a_sum_that_begins_or_ends_with_the_dot_is_a_sum(): void
    {
        $saving = $this->add();

        foreach (['.৫০' => 50, '৫.' => 5_50, '+০১.২৫' => 6_75] as $typed => $held) {
            $this->post(route('panel.home_savings.pay.store', $saving), ['amount' => $typed, 'day' => '2026-12-24', 'account_id' => $this->homeAccount('1010'), 'form_key' => (string) Str::uuid()])->assertSessionHasNoErrors()->assertRedirect(route('panel.home_savings.show', $saving));
            $this->assertSame($held, Savings::held($saving));
        }

        $this->assertSame([0, 0, 999999999999_99], array_map(\App\Modules\Ledger\Support\Money::toPaisa(...), ['0', '0.00', '999999999999.99']));

        foreach (['', '.', '+', '-5', '1.234', '1e3'] as $no) {
            try {
                \App\Modules\Ledger\Support\Money::toPaisa($no);
                $this->fail('Taken as a sum: '.$no);
            } catch (\InvalidArgumentException) {
            }
        }
    }

    public function test_the_form_refuses_in_words_at_its_box(): void
    {
        $this->post(route('panel.home_savings.store'), [])->assertSessionHasErrors(['kind', 'name', 'from_on', 'form_key']);
        $good = ['kind' => 'fdr', 'name' => 'FDR এক', 'from_on' => '2026-12-01', 'until_on' => '2027-12-01', 'form_key' => (string) Str::uuid()];
        $this->post(route('panel.home_savings.store'), ['until_on' => ''] + $good)->assertSessionHasErrors('until_on');
        $this->post(route('panel.home_savings.store'), ['until_on' => '2026-11-01'] + $good)->assertSessionHasErrors('until_on');
        $this->post(route('panel.home_savings.store'), ['first' => '500', 'account_id' => ''] + $good)->assertSessionHasErrors('account_id');
        $this->post(route('panel.home_savings.store'), ['kind' => 'goal'] + $good)->assertSessionHasErrors('target');
        $this->post(route('panel.home_savings.store'), ['kind' => 'dps', 'pay_freq' => 'monthly'] + $good)->assertSessionHasErrors('pay_from');
        $this->assertSame(0, HomeSaving::query()->count());
        $this->assertSame(0, DB::table('operations')->count());

        // A box of another kind is not taken over.
        $this->post(route('panel.home_savings.store'), ['target' => '900'] + $good)->assertSessionHasNoErrors();
        $this->assertSame(['name' => 'FDR এক'], HomeSaving::query()->sole()->content());
        $this->post(route('panel.home_savings.store'), $good)->assertSessionHasNoErrors();
        $this->assertSame(1, HomeSaving::query()->count());
    }

    public function test_every_way_money_comes_out_has_its_page(): void
    {
        $saving = $this->add(['kind' => 'certificate', 'name' => 'সঞ্চয়পত্র', 'until_on' => '2029-11-05', 'already' => '100000']);
        $this->complete($this->get(route('panel.home_savings.back', $saving)))->assertSee(__('home_savings.way_text.renew'));
        foreach (Savings::WAYS as $way) {
            $this->complete($this->get(route('panel.home_savings.back', [$saving, 'way' => $way])))->assertSee(__('home_savings.ways.'.$way));
        }

        $form = ['day' => '2026-12-24', 'account_id' => $this->homeAccount('1020')];
        $send = fn (array $more) => $this->post(route('panel.home_savings.back.store', $saving), $more + $form + ['form_key' => (string) Str::uuid()]);
        $send(['way' => 'profit', 'got' => '২,৭০০', 'tax' => '৩০০'])->assertSessionHasNoErrors()->assertSessionHas('success', __('home_savings.done.profit', ['profit' => '৳৩,০০০.০০']));
        $send(['way' => 'part', 'got' => '100'])->assertSessionHasErrors('principal');
        $send(['way' => 'renew'])->assertSessionHasErrors('until_on');
        $send(['way' => 'gift', 'got' => '100'])->assertSessionHasErrors('way');
        $send(['way' => 'all', 'got' => '90000'])->assertSessionHasErrors('charge');
        $send(['way' => 'renew', 'until_on' => '2030-01-05', 'got' => ''])->assertSessionHasNoErrors();
        $send(['way' => 'all', 'got' => '99000', 'charge' => '1000', 'words' => 'ভেঙে ফেললাম'])->assertSessionHasNoErrors();
        $page = $this->complete($this->get(route('panel.home_savings.show', $saving)));
        $page->assertSee(__('home_savings.entry.early'))->assertSee('ভেঙে ফেললাম')->assertDontSee(route('panel.home_savings.pay', $saving))->assertSee(__('home_savings.resume'));
        $this->get(route('panel.home_savings.pay', $saving))->assertRedirect(route('panel.home_savings.show', $saving));
        $this->get(route('panel.home_savings.edit', $saving))->assertRedirect();

        $last = Voucher::query()->where('voucher_type', 'home_saving_back')->where('notes', 'like', 'hw1:%')->sole();
        $this->get(route('panel.vouchers.show', $last))->assertOk()->assertSee(route('panel.home_savings.show', $saving));
        $undo = route('panel.home_savings.undo', [$saving, $last]);
        $this->post($undo, ['reason' => 'because'])->assertSessionHasErrors('reason');
        $this->post($undo, ['reason' => 'mistake'])->assertSessionHasNoErrors();
        $this->assertSame(100000_00, Savings::held($saving));
        $this->complete($this->get(route('panel.home_savings.show', $saving)))->assertSee(__('home_savings.undo_reasons.mistake'));
    }

    public function test_details_change_and_the_kind_stays(): void
    {
        $saving = $this->add();
        $this->complete($this->get(route('panel.home_savings.edit', $saving)))->assertSee('1234567890');
        $this->put(route('panel.home_savings.update', $saving), ['kind' => 'goal', 'name' => 'নতুন নাম', 'instalment' => '3000', 'pay_freq' => 'weekly', 'pay_from' => '2026-12-26', 'from_on' => '2026-11-05', 'until_on' => '2031-11-05'])->assertSessionHasNoErrors();
        $saving->refresh();
        $this->assertSame(['dps', 'নতুন নাম', 300000, 'weekly'], [$saving->kind, $saving->name(), $saving->said('instalment_paisa'), $saving->pay_freq]);
        $this->assertSame(1, DB::table('schedules')->where('schedule_type', 'home_saving_pay')->where('status', 'active')->count());
        $this->post(route('panel.home_savings.move', $saving), ['to' => 'cancelled'])->assertSessionHasNoErrors();
        $this->complete($this->get(route('panel.home_savings.index')))->assertSee(__('home_savings.done_list', ['n' => '১']));
    }

    public function test_a_viewer_only_looks_and_strangers_see_nothing(): void
    {
        $saving = $this->add();
        $home = $this->home;
        $this->signInStaff($home, 'viewer');
        $this->get(route('panel.home_savings.show', $saving))->assertOk()->assertDontSee(route('panel.home_savings.back', $saving))->assertDontSee('✓');
        $this->get(route('panel.home_savings.create'))->assertForbidden();
        $this->post(route('panel.home_savings.pay.store', $saving), [])->assertForbidden();

        ['business' => $other] = $this->signInOwner('personal');
        $this->get(route('panel.home_savings.show', $saving))->assertNotFound();
        $this->post(route('panel.home_savings.move', $saving), ['to' => 'cancelled'])->assertNotFound();
        $this->get(route('panel.home_savings.index'))->assertOk()->assertDontSee('বেতনের DPS');
        // A shop has no such page.
        $this->signInOwner('retail');
        $this->assertContains($this->get(route('panel.home_savings.index'))->getStatusCode(), [302, 403, 404]);
    }

    public function test_every_page_in_english(): void
    {
        $saving = $this->add(['already' => '5000', 'until_on' => '2026-12-20']);
        $goal = $this->add(['kind' => 'goal', 'name' => 'হজ', 'target' => '600000', 'pay_freq' => '', 'pay_from' => '', 'until_on' => '2028-04-30', 'first' => '100', 'account_id' => $this->homeAccount('1010')]);
        $this->withSession(['locale' => 'en']);
        foreach ([route('panel.home_savings.index'), route('panel.home_savings.create'), route('panel.home_savings.create', ['kind' => 'other']), route('panel.home_savings.show', $saving), route('panel.home_savings.show', $goal), route('panel.home_savings.edit', $goal),
            route('panel.home_savings.pay', $saving), route('panel.home_savings.back', $saving), route('panel.home_savings.back', [$saving, 'way' => 'renew'])] as $url) {
            $this->complete($this->get($url));
        }
        $this->get(route('panel.home_savings.index'))->assertSee('Put away in all')->assertSee('Ended on')->assertSeeInOrder(['বেতনের DPS', 'হজ']);
        $this->get(route('panel.tasks.index'))->assertOk();
    }
}
