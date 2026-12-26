<?php

namespace App\Modules\PaddyBuys\Tests;

use App\Models\Voucher;
use App\Modules\MillRuns\Tests\MillSetup;
use App\Modules\PaddyBuys\Models\PaddyBuy;
use App\Modules\PaddyBuys\Support\PaddyBuys;
use App\Modules\Parties\Models\Party;
use App\Modules\Purchases\Support\PurchaseBook;
use App\Modules\Purchases\Support\Suppliers;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/** M61.01 Buying paddy: one common purchase with its weighing, sums, undo, the slip, who may. Added by hand (batch 37). */
class PaddyBuysTest extends TestCase
{
    use MillSetup;
    use RefreshDatabase;

    /** @param array<string, mixed> $more @return array<string, mixed> */
    private function form(array $more = []): array
    {
        return $more + ['form_key' => (string) Str::uuid(), 'day' => '২০২৬-১২-২০', 'item_id' => $this->goods['paddy'], 'maunds' => '৫০', 'kilos' => '১০', 'sacks' => '৪০', 'off' => '১', 'off_how' => 'maund', 'maund_price' => '১,২৮০', 'carriage' => '৫০০', 'labour' => '৩২০', 'moisture' => '১৪.৫',
            'party_name' => 'করিম মিয়া', 'pay' => 'part', 'paid' => '৪০,০০০', 'account_id' => $this->account('1010'), 'note' => 'প্রথম চালান'];
    }

    public function test_one_form_writes_one_common_purchase_with_its_weighing(): void
    {
        $this->clean($this->get(route('panel.paddy_buys.create')))->assertSee('ধলতা');
        $this->post(route('panel.paddy_buys.store'), $this->form())->assertSessionHasNoErrors()->assertRedirect();
        $row = PaddyBuy::query()->firstOrFail();
        // 2010 kg on the scale, 1 kg of each 40 off: 50.25 kg.
        $this->assertSame([2010000, 50250, 1959750, 40, '14.5'], [$row->gross(), $row->off(), $row->net(), $row->sacks, $row->moisture]);
        $v = $row->voucher;
        // 48.99375 maunds do not come out even: in kilos at ৳32: ৳62,712.
        $this->assertSame(['purchase', 6271200, 4000000], [$v->voucher_type, (int) $v->total_paisa, (int) $v->paid_paisa]);
        $this->assertSame([1959750, 6271200 + 82000], $this->held('paddy'));
        $party = Party::query()->where('name', 'করিম মিয়া')->firstOrFail();
        $this->assertSame(2271200, Suppliers::owed($this->business, (string) $party->id));
        $this->assertSame(-(4000000 + 82000), $this->net('1010'));
        $this->assertBooksHoldTheStock();

        $this->clean($this->get(route('panel.paddy_buys.show', $row)))->assertSee('৪৮ মণ ৩৯.৭৫ কেজি')->assertSee('৳২২,৭১২.০০')->assertSee('প্রথম চালান');
        $this->clean($this->get(route('panel.paddy_buys.slip', $row)))->assertSee('করিম মিয়া')->assertSee('৪০');
        $this->clean($this->get(route('panel.purchases.show', $v)));
        $this->clean($this->get(route('panel.paddy_buys.index')))->assertSee('করিম মিয়া')->assertSee('৪৮ মণ ৩৯.৭৫ কেজি')->assertSee('৳১,২৮০.০০');
    }

    public function test_even_maunds_cost_what_he_says_to_the_paisa(): void
    {
        // 1,000 kg less 40 kg: 24 maunds at ৳1,277.33.
        $row = $this->buy('paddy', 1000, 0, more: ['maund_price_paisa' => 127733, 'off' => 40000, 'off_how' => 'kg']);
        $this->assertSame(24 * 127733, (int) $row->voucher->total_paisa);
        $this->assertSame([960000, 24 * 127733], $this->held('paddy'));
        $this->assertNull($row->off_per_maund);
    }

    public function test_what_is_refused(): void
    {
        $this->post(route('panel.paddy_buys.store'), $this->form(['maunds' => '', 'kilos' => '0', 'maund_price' => '', 'day' => '2026-12-23']))->assertSessionHasErrors(['kilos', 'maund_price', 'day']);
        $this->post(route('panel.paddy_buys.store'), $this->form(['party_name' => '', 'pay' => 'none']))->assertSessionHasErrors('party_id');
        $this->post(route('panel.paddy_buys.store'), $this->form(['paid' => '99999999']))->assertSessionHasErrors('paid');
        $this->post(route('panel.paddy_buys.store'), $this->form(['off_how' => 'kg', 'off' => '2010']))->assertSessionHasErrors('off');
        $this->post(route('panel.paddy_buys.store'), $this->form(['item_id' => $this->goods['rice']]))->assertSessionHasErrors('item_id');
        $this->post(route('panel.paddy_buys.store'), $this->form(['maunds' => ['1'], 'party_name' => ['x'], 'day' => ['x']]))->assertSessionHasErrors(['maunds', 'party_name', 'day']);
        $this->clean($this->get(route('panel.paddy_buys.create')));
        $this->assertSame(0, PaddyBuy::query()->count() + Voucher::query()->ofType('purchase')->count());
        // The same form twice is one purchase.
        $form = $this->form();
        $this->post(route('panel.paddy_buys.store'), $form)->assertSessionHasNoErrors();
        $this->post(route('panel.paddy_buys.store'), $form)->assertSessionHasNoErrors();
        $this->assertSame([1, 1], [PaddyBuy::query()->count(), Party::query()->where('name', 'করিম মিয়া')->count()]);
    }

    public function test_taken_back_here_or_on_the_common_page_and_mended_there(): void
    {
        $row = $this->buy('paddy', 400, 1000);
        $this->post(route('panel.paddy_buys.undo', $row), ['reason' => 'ওজন ভুল লেখা ছিল'])->assertRedirect(route('panel.paddy_buys.show', $row))->assertSessionHasNoErrors();
        $this->assertFalse($row->refresh()->voucher->isPosted());
        $this->assertSame([[0, 0], 0], [$this->held('paddy'), $this->net('1010')]);
        $this->clean($this->get(route('panel.paddy_buys.show', $row)))->assertSee('ওজন ভুল লেখা ছিল')->assertDontSee('এই কেনা বাতিল করুন');
        $this->clean($this->get(route('panel.paddy_buys.index')))->assertSee('বাতিল করা হয়েছে');

        // Mended on the common page: the old one is crossed out here, the new one is in the list and the sums.
        $row = $this->buy('paddy', 800, 1000);
        $line = ['item_id' => $this->goods['paddy'], 'unit_id' => (string) DB::table('units')->where('key', 'maund')->value('id'), 'qty' => '19', 'rate' => '1000'];
        [, $new] = PurchaseBook::correct($this->business, $row->voucher, ['voucher_date' => '2026-12-10', 'pay_mode' => 'full', 'payments' => [['account_id' => $this->account('1010')]], 'lines' => [$line]], 'ওজন ভুল লেখা ছিল', (string) $this->user->id);
        $this->assertTrue($new->is(PaddyBuys::mended($row->refresh())));
        $this->clean($this->get(route('panel.paddy_buys.show', $row)))->assertSee('ঠিক করা কেনা');
        $ids = PaddyBuys::vouchers($this->business, '2026-12-01', '2026-12-31')->posted()->pluck('id')->all();
        $this->assertSame([(string) $new->id], $ids);
        $this->assertSame(['n' => 1, 'kg' => 760000, 'price' => 1900000, 'charges' => 0, 'sacks' => 0], PaddyBuys::add(PaddyBuys::rows($this->business, $ids)));
        $this->clean($this->get(route('panel.paddy_buys.index')))->assertSee('সাধারণ কেনার পাতায় লেখা')->assertSee('১৯ মণ');
        $this->assertBooksHoldTheStock();
    }

    public function test_paper_excel_and_the_usual_allowance(): void
    {
        $this->put(route('panel.mill_settings.update'), ['does' => 'mill', 'off_per_maund' => '১.৫'])->assertSessionHasNoErrors();
        $this->clean($this->get(route('panel.paddy_buys.create')))->assertSee('value="১.৫"', false);
        $this->buy('paddy', 400, 1000, more: ['party_name' => 'হাসান আলী', 'sacks' => 8]);
        $this->clean($this->get(route('panel.paddy_buys.print')))->assertSee('হাসান আলী')->assertSee('৪০০');
        $this->get(route('panel.paddy_buys.export'))->assertOk()->assertHeader('content-type', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
        $this->clean($this->get(route('panel.paddy_buys.index', ['period' => 'last_month'])))->assertDontSee('হাসান আলী');
    }

    public function test_who_may(): void
    {
        $row = $this->buy('paddy', 400, 1000, more: ['party_name' => 'হাসান আলী']);
        $this->only(['agri.rice_mill.mill.view']);
        $this->clean($this->get(route('panel.paddy_buys.index')))->assertSee('হাসান আলী')->assertDontSee('৳')->assertDontSee('ধান কিনলাম');
        $this->clean($this->get(route('panel.paddy_buys.show', $row)))->assertDontSee('৳');
        $this->clean($this->get(route('panel.paddy_buys.print')))->assertDontSee('৳১,০০০');
        $this->get(route('panel.paddy_buys.slip', $row))->assertForbidden();
        $this->get(route('panel.paddy_buys.create'))->assertForbidden();
        $this->post(route('panel.paddy_buys.undo', $row), ['reason' => 'ওজন ভুল লেখা ছিল'])->assertForbidden();
        // Without the key of adding people a typed name is left out.
        $this->only(['agri.rice_mill.mill.view', 'core.purchase.purchase.create', 'core.purchase.purchase.view']);
        $this->post(route('panel.paddy_buys.store'), $this->form(['pay' => 'none']))->assertSessionHasErrors('party_id');
        $this->only(['core.purchase.purchase.view']);
        $this->get(route('panel.paddy_buys.index'))->assertForbidden();

        [$other, $theirs] = $this->owner('ricemill');
        $this->millOn($theirs);
        $this->asMember($other, $theirs);
        $this->get(route('panel.paddy_buys.show', $row))->assertNotFound();
        $this->get(route('panel.paddy_buys.slip', $row))->assertNotFound();
        $this->get(route('panel.paddy_buys.create'))->assertRedirect(route('panel.mill_goods.index'));
        $this->clean($this->get(route('panel.paddy_buys.index')))->assertDontSee('হাসান আলী');
    }

    public function test_pages_in_english_and_no_mobile_on_the_slip(): void
    {
        $this->englishNames();
        $party = Party::query()->create(['name' => 'Karim', 'mobile' => '+8801712345678']);
        $row = $this->buy('paddy', 410, 1000, more: ['party_id' => (string) $party->id, 'pay' => 'none', 'off' => 1000, 'off_how' => 'maund', 'moisture' => '15', 'carriage_paisa' => 10000]);

        foreach ([route('panel.paddy_buys.index'), route('panel.paddy_buys.create'), route('panel.paddy_buys.show', $row)] as $url) {
            $this->english($url);
        }
        foreach ([route('panel.paddy_buys.show', $row), route('panel.paddy_buys.slip', $row), route('panel.paddy_buys.print')] as $url) {
            $this->clean($this->get($url))->assertDontSee('1712345678')->assertDontSee('১৭১২৩৪৫৬৭৮');
        }

        $this->assertSame(0, DB::table('audit_logs')->where('business_id', $this->business->id)->where('event', 'like', 'agri.rice_mill%')->whereRaw("(coalesce(summary, '') || coalesce(meta::text, '')) like ?", ['%Karim%'])->count());
    }
}
