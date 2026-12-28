<?php

namespace App\Modules\BuildQuotes\Tests;

use App\Modules\BuildGoods\Models\BuildGood;
use App\Modules\BuildGoods\Tests\HardwareSetup;
use App\Modules\BuildQuotes\Models\BuildQuote;
use App\Modules\BuildQuotes\Support\Quotes;
use App\Modules\PriceChanges\Models\PriceChange;
use App\Modules\PriceChanges\Support\PriceChanges;
use App\Modules\SiteCredits\Support\Sites;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/** M64.04, M64.05 Buying prices, sums in the change log, names with code in them, and rows of another shop. Added by hand (batch 39, review). */
class QuotePrivacyTest extends TestCase
{
    use HardwareSetup;
    use RefreshDatabase;

    private function rod(string $name = 'Rod 12'): BuildGood
    {
        $rod = $this->good('rod', ['size' => '12', 'brand' => 'Demo Steel'], ['name' => $name, 'sell_price' => '92000', 'buy_price' => '87654']);
        $this->buy($rod, '3', 'ton', '87654');

        return $rod;
    }

    /** @param array<string, mixed> $more @return array<string, mixed> */
    private function form(BuildGood $good, array $more = []): array
    {
        return $more + ['form_key' => (string) Str::uuid(), 'party_id' => (string) $this->party('Karim')->id, 'work' => 'Six floors', 'hold_days' => '7', 'carrying' => 'open', 'lines' => [['what' => $good->item_id.':'.$this->unit('ton'), 'qty' => '2']]];
    }

    public function test_buying_prices_are_on_no_page_of_who_may_not_see_them(): void
    {
        $rod = $this->rod();
        $quote = Quotes::save($this->business, null, $this->form($rod), $this->by());
        $change = PriceChanges::save($this->business, null, ['form_key' => (string) Str::uuid(), 'brand' => 'Demo Steel', 'holds_from' => PriceChanges::today(), 'lines' => [(string) $rod->item_id => ['unit' => $this->unit('ton'), 'old_buy' => '87654', 'new_buy' => '89321', 'new_sell' => '92100']]], true, $this->by());
        $this->get(route('panel.price_changes.show', $change->id))->assertOk()->assertSee('৮৯,৩২১');
        $this->only(['core.sales.quotation.view', 'core.sales.quotation.create', 'core.sales.quotation.update', 'core.inventory.item.view', 'commerce.hardware.price.manage', 'core.report.report.view', 'core.report.report.export', 'core.report.dashboard.view']);
        $edit = PriceChanges::save($this->business, null, ['form_key' => (string) Str::uuid(), 'brand' => 'Demo Steel', 'holds_from' => '2099-01-01', 'lines' => [(string) $rod->item_id => ['unit' => $this->unit('ton'), 'new_buy' => '89321', 'new_sell' => '92200']]], true, null);

        $pages = [route('panel.build_quotes.create'), route('panel.build_quotes.edit', $quote->id), route('panel.build_quotes.show', $quote->id), route('panel.price_changes.index'), route('panel.price_changes.show', $change->id), route('panel.price_changes.good', $rod->item_id), route('panel.price_changes.edit', $edit->id), route('panel.price_changes.create', ['brand' => 'Demo Steel'])];
        foreach (['csv', 'pdf'] as $format) {
            $pages[] = route('panel.price_changes.report', ['export' => $format]);
            $pages[] = route('panel.price_changes.show', ['change' => $change->id, 'export' => $format]);
        }
        foreach ($pages as $url) {
            $html = (string) $this->get($url)->assertOk()->getContent();
            $this->assertSame(0, preg_match('/8[79],?(654|321)|৮[৭৯],?(৬৫৪|৩২১)/u', $html, $m), $url.': '.($m[0] ?? ''));
        }
    }

    public function test_the_change_log_has_no_sum_of_an_export(): void
    {
        Quotes::save($this->business, null, $this->form($this->rod()), $this->by());
        $this->get(route('panel.build_quotes.report', ['export' => 'csv']))->assertOk();
        $meta = (string) DB::table('audit_logs')->where('event', 'commerce.hardware.build_quotes.exported')->value('meta');
        $this->assertNotSame('', $meta);
        $this->assertStringNotContainsString('৳', (string) json_encode(json_decode($meta, true), JSON_UNESCAPED_UNICODE));
    }

    public function test_a_name_with_code_in_it_stays_a_name(): void
    {
        $rod = $this->rod('Rod </script><img src=x onerror=alert(1)>');
        $quote = Quotes::save($this->business, null, $this->form($rod, ['work' => '<img src=x onerror=alert(2)>']), $this->by());
        foreach (['create' => null, 'edit' => $quote->id, 'show' => $quote->id, 'index' => null] as $page => $id) {
            $this->get(route('panel.build_quotes.'.$page, $id))->assertOk()->assertDontSee('<img src=x', false);
        }
    }

    public function test_goods_a_site_or_a_customer_of_another_shop_are_refused(): void
    {
        $rod = $this->rod();
        $form = $this->form($rod);
        $site = Sites::add($this->business, ['party_id' => $form['party_id'], 'name' => 'Their house'], $this->by());
        $change = PriceChanges::save($this->business, null, ['form_key' => (string) Str::uuid(), 'brand' => 'Demo Steel', 'holds_from' => PriceChanges::today(), 'lines' => [(string) $rod->item_id => ['unit' => $this->unit('ton'), 'new_sell' => '92100']]], true, $this->by());
        [$this->user, $this->business] = $this->owner('hardware');
        $this->hardwareOn($this->business);
        $mine = $this->rod('Rod mine');
        $own = $this->form($mine);
        $this->post(route('panel.build_quotes.store'), $this->form($rod, ['party_id' => $own['party_id']]))->assertSessionHasErrors('lines.0.what');
        $this->post(route('panel.build_quotes.store'), ['party_id' => $form['party_id']] + $own)->assertSessionHasErrors('party_id');
        $this->post(route('panel.build_quotes.store'), ['site_id' => (string) $site->id] + $own)->assertSessionHasErrors('site_id');
        $this->post(route('panel.price_changes.store'), ['form_key' => (string) Str::uuid(), 'party_id' => $form['party_id'], 'holds_from' => PriceChanges::today(), 'lines' => [(string) $mine->item_id => ['unit' => $this->unit('ton'), 'new_sell' => '9']]])->assertSessionHasErrors('party_id');
        $this->post(route('panel.price_changes.store'), ['form_key' => (string) Str::uuid(), 'brand' => 'Demo Steel', 'holds_from' => PriceChanges::today(), 'below_ok' => '1', 'lines' => [(string) $rod->item_id => ['unit' => $this->unit('ton'), 'new_sell' => '9000']]])->assertSessionHas('error');
        $this->post(route('panel.price_changes.undo', $change->id))->assertNotFound();
        $this->get(route('panel.price_changes.good', $rod->item_id))->assertNotFound();
        $this->assertSame([0, 0], [BuildQuote::query()->withoutGlobalScopes()->count(), PriceChange::query()->withoutGlobalScopes()->where('id', '!=', $change->id)->count()]);
    }
}
