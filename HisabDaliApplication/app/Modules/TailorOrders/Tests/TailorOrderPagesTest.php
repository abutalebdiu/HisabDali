<?php

namespace App\Modules\TailorOrders\Tests;

use App\Modules\Parties\Models\Party;
use App\Modules\Reports\Support\ReportPeriod;
use App\Modules\TailorMeasures\Models\TailorMeasure;
use App\Modules\TailorMeasures\Support\Figures;
use App\Modules\TailorOrders\Database\Seeders\TailorDemo;
use App\Modules\TailorOrders\Models\TailorOrder;
use App\Modules\TailorOrders\Support\OrderMoney;
use App\Modules\TailorOrders\Support\OrderReport;
use App\Modules\Vat\Models\VatRate;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Tests\TestCase;

/** M62.02 The pages of an order: the form in Bangla digits with a new customer and figures, the memo without them, rights, changing, calling off, the report and the demo. Added by hand (batch 37). */
class TailorOrderPagesTest extends TestCase
{
    use RefreshDatabase;
    use TailorSetup;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpTailor();
    }

    public function test_a_whole_order_from_the_form(): void
    {
        $this->clean($this->get('/panel/tailor_orders/create?q=মালেক'))->assertSee('আবদুল মালেক');
        $this->clean($this->get('/panel/tailor_orders/create?party='.$this->malek->getKey()));
        $row = ['garment_id' => (string) $this->panjabi->getKey(), 'pieces' => '২', 'for_whom' => 'ছেলে', 'figures' => ['length' => '৩০½', 'chest' => '৩২'], 'sit' => 'ঢিলা', 'model' => 'চায়না কলার', 'cloth' => 'shop', 'cloth_item_id' => (string) $this->cloth->getKey(), 'cloth_qty' => '২.৫', 'cloth_rate' => '১৬০', 'swatch' => '1'];
        $form = ['form_key' => (string) Str::uuid(), 'name' => 'হাবিব মোল্লা', 'mobile' => '০১৭১১৫৫৬৬০১', 'lines' => [$row, ['garment_id' => '', 'pieces' => '1']], 'due_on' => '2027-01-03', 'trial_on' => '2027-01-01', 'urgent' => '1', 'urgent_sum' => '১০০', 'paid' => '৫০০', 'account_id' => $this->cash];

        // The buttons without the script: only the page again.
        $this->post('/panel/tailor_orders', $form + ['boxes' => '1'])->assertRedirect();
        $this->clean($this->get('/panel/tailor_orders/create'))->assertSee('৩০½');
        $this->assertSame(0, TailorOrder::query()->withoutGlobalScope('business')->count());

        $this->post('/panel/tailor_orders', $form)->assertSessionHasNoErrors();
        $this->post('/panel/tailor_orders', $form)->assertRedirect();
        $order = TailorOrder::query()->withoutGlobalScope('business')->sole();
        $this->assertSame('হাবিব মোল্লা', $order->party->name);
        // 2 x 450 + 100 + 2.5 x 160
        $this->assertSame([1400, 500, 900], $this->sums($order));
        $this->assertSame([['লম্বা', '৩০½'], ['বুক', '৩২']], Figures::rows($order->lines()->first()->figures));
        $this->assertSame('ছেলে', TailorMeasure::query()->withoutGlobalScope('business')->sole()->for_whom);

        foreach (['bn', 'en'] as $locale) {
            $this->withSession(['locale' => $locale]);
            foreach (['', '/memo', '/edit', '/cancel'] as $page) {
                $this->clean($this->get('/panel/tailor_orders/'.$order->getKey().$page));
            }
            foreach (['/panel/tailor_orders', '/panel/tailor_orders/create?party='.$order->party_id, '/panel/tailor_orders?q=হাবিব', '/panel/tailor_orders?q=1-2', '/panel/tailor_orders/report', '/panel/tailor_orders/report?by=garment', '/panel/tailor_orders/report?by=state'] as $page) {
                $this->clean($this->get($page));
            }
        }

        $this->withSession(['locale' => 'bn']);
        $this->get('/panel/tailor_orders/'.$order->getKey().'/memo')->assertDontSee('৩০½')->assertDontSee('1711556601')->assertSee('চায়না কলার');
        $this->get('/panel/tailor_orders?q=হাবিব')->assertSee('হাবিব মোল্লা');
        $this->get('/panel/tailor_orders?q=নেই')->assertDontSee('হাবিব মোল্লা');

        $line = (string) $order->lines()->first()->getKey();
        $this->put('/panel/tailor_orders/'.$order->getKey(), ['lines' => [$line => ['pieces' => '১', 'price' => '৪০০', 'model' => 'সাদা বোতাম', 'figures' => ['length' => '৩১']]], 'due_on' => '2027-01-04', 'trial_on' => ''])->assertSessionHasNoErrors();
        $this->assertSame([40000, null, 'সাদা বোতাম'], [$order->refresh()->total_paisa, $order->trial_on, $order->lines()->first()->model]);
        $this->assertSame([['লম্বা', '৩১']], Figures::rows($order->lines()->first()->figures));
        $this->post('/panel/tailor_orders/'.$order->getKey().'/pay', ['form_key' => (string) Str::uuid(), 'paid' => '৩০০'])->assertSessionHas('success');
        $this->assertSame([800, 800, 0], $this->sums($order));
        $this->post('/panel/tailor_orders/'.$order->getKey().'/cancel', ['form_key' => (string) Str::uuid()])->assertSessionHasErrors('reason');
        $this->post('/panel/tailor_orders/'.$order->getKey().'/cancel', ['form_key' => (string) Str::uuid(), 'reason' => 'মত বদল', 'cloth_back' => '1', 'back' => '৩০০'])->assertSessionHas('success');
        $this->clean($this->get('/panel/tailor_orders/'.$order->getKey()))->assertSee('৳৫০০');
        $this->post('/panel/tailor_orders/'.$order->getKey().'/settle', ['form_key' => (string) Str::uuid(), 'back' => '৫০০', 'account_id' => $this->cash])->assertSessionHas('success');
        $this->assertSame([0, 0, 0], [OrderMoney::figures($order)['over'], $this->income(), $this->balance('1010')]);
    }

    public function test_wrong_input_goes_back_to_its_box(): void
    {
        $post = fn (array $more) => $this->post('/panel/tailor_orders', $more + ['form_key' => (string) Str::uuid(), 'party_id' => (string) $this->malek->getKey(), 'lines' => [['garment_id' => (string) $this->panjabi->getKey()]]]);
        $post(['lines' => []])->assertSessionHasErrors('lines');
        $post(['lines' => [['garment_id' => (string) $this->panjabi->getKey(), 'figures' => ['length' => '৪০.৩']]]])->assertSessionHasErrors('lines.0.figures.length');
        $post(['lines' => [2 => ['garment_id' => (string) $this->shirt->getKey()]]])->assertSessionHasErrors('lines.2.price');
        $post(['lines' => [['garment_id' => (string) $this->panjabi->getKey(), 'cloth' => 'shop']]])->assertSessionHasErrors('lines.0.cloth_item_id');
        $post(['party_id' => null])->assertSessionHasErrors('name');
        $post(['lines' => 'x', 'name' => ['y']])->assertSessionHasErrors();
        // More cloth than there is.
        $post(['lines' => [['garment_id' => (string) $this->panjabi->getKey(), 'cloth' => 'shop', 'cloth_item_id' => (string) $this->cloth->getKey(), 'cloth_qty' => '5000']]])->assertRedirect();
        $this->clean($this->get('/panel/tailor_orders/create'));

        // A customer of somebody else.
        $foreign = Party::query()->withoutGlobalScope('business')->find($this->malek->getKey());
        ['business' => $other] = $this->signInOwner('clothing');
        \App\Models\BusinessModule::query()->updateOrCreate(['business_id' => $other->getKey(), 'module' => 'M62'], ['enabled' => true]);
        $this->post('/panel/tailor_orders', ['form_key' => (string) Str::uuid(), 'party_id' => (string) $foreign->getKey(), 'lines' => [['garment_id' => (string) $this->panjabi->getKey()]]])->assertSessionHasErrors();
        $this->assertSame(0, TailorOrder::query()->withoutGlobalScope('business')->where('business_id', $other->getKey())->count());
    }

    public function test_who_takes_orders_sets_no_prices_and_does_not_call_off(): void
    {
        $order = $this->order();
        $this->only(['commerce.tailoring.order.view', 'commerce.tailoring.order.create']);
        $this->clean($this->get('/panel/tailor_orders/create'))->assertDontSee('lines[0][price]', false);
        $this->post('/panel/tailor_orders', ['form_key' => (string) Str::uuid(), 'party_id' => (string) $this->malek->getKey(), 'lines' => [['garment_id' => (string) $this->panjabi->getKey(), 'price' => '1']]])->assertSessionHasErrors('lines.0.price');

        foreach (['/edit', '/cancel'] as $page) {
            $this->get('/panel/tailor_orders/'.$order->getKey().$page)->assertForbidden();
        }

        $this->post('/panel/tailor_garments', [])->assertForbidden();
        $this->get('/panel/tailor_settings')->assertForbidden();
        $this->asOwner();
        \App\Models\BusinessModule::query()->where('business_id', $this->shop->getKey())->where('module', 'M62')->update(['enabled' => false]);
        $this->shop->unsetRelations();
        $this->freshAccess();
        $this->assertNotSame(200, $this->get('/panel/tailor_orders')->getStatusCode());
    }

    public function test_the_expected_vat_is_that_of_the_bill_and_the_report_is_the_ledger(): void
    {
        $rate = VatRate::query()->forceCreate(['business_id' => $this->shop->getKey(), 'name' => '১৫%', 'percent' => 15, 'kind' => 'standard', 'active' => true]);

        foreach ([false, true] as $inside) {
            $this->shop->forceFill(['settings' => ['vat' => ['enabled' => true, 'registration' => 'registered', 'default_rate_id' => (string) $rate->getKey(), 'prices_include_vat' => $inside]] + (array) $this->shop->fresh()->settings])->save();
            $order = $this->order(more: ['discount_type' => 'percent', 'discount_value' => '7.5', 'urgent' => true, 'urgent_paisa' => 3333]);
            $before = OrderMoney::figures($order);
            $this->assertGreaterThan(0, $before['vat']);
            $this->assertSame($inside, $before['total'] === $order->total_paisa);
            $this->steps($order);
            $this->give($order);
            $this->assertSame($before['total'], OrderMoney::figures($order)['total']);
        }

        $period = ReportPeriod::fromRequest(Request::create('/x', 'GET', ['from' => '2026-12-01', 'to' => '2026-12-31']));
        $this->assertSame($this->income(), OrderReport::report($this->shop, $period, 'garment')['sums']['income']);
    }

    public function test_the_report_goes_out_and_the_demo_is_whole(): void
    {
        \App\Modules\TailorMeasures\Models\TailorGarment::query()->withoutGlobalScope('business')->delete();
        TailorDemo::fill($this->shop, $this->by);
        TailorDemo::fill($this->shop, $this->by);
        $this->assertSame(['active', 'delivered', 'planned', 'ready'], TailorOrder::query()->withoutGlobalScope('business')->orderBy('state')->pluck('state')->all());
        $this->assertSame(20000, OrderReport::owed($this->shop)['sum']);
        $this->asOwner();

        foreach (['/panel/tailor_orders', '/panel/tailor_work', '/panel/tailor_deliveries', '/panel/tailor_sms', '/panel/tailor_measures', '/panel/tailor_orders/report?by=garment'] as $url) {
            $this->clean($this->get($url));
        }

        $this->get('/panel/tailor_orders/report?by=day&export=xlsx')->assertOk();
        $this->assertStringNotContainsString('নমুনা)', $this->get('/panel/tailor_orders/report?by=day&export=csv')->assertOk()->getContent());
    }

    public function test_a_row_without_clothes_is_not_left_out_without_a_word(): void
    {
        $form = ['form_key' => (string) Str::uuid(), 'name' => 'হাবিব মোল্লা', 'mobile' => '০১৭১১৫৫৬৬০১', 'lines' => [['garment_id' => (string) $this->panjabi->getKey(), 'pieces' => '1', 'price' => '450'], ['garment_id' => '', 'pieces' => '2', 'model' => 'গোল গলা']]];
        $this->from('/panel/tailor_orders/create')->post('/panel/tailor_orders', $form)->assertSessionHasErrors('lines.1.garment_id');
        $this->assertSame(0, TailorOrder::query()->withoutGlobalScope('business')->count());
        // The row is open on the page that comes back, with what was typed.
        $page = (string) $this->clean($this->from('/panel/tailor_orders/create')->followingRedirects()->post('/panel/tailor_orders', $form))->assertSee('গোল গলা')->getContent();
        $this->assertMatchesRegularExpression('/data-row="1"\s*>/', $page);
        $this->assertMatchesRegularExpression('/data-row="2"\s+data-spare/', $page);
    }
}
