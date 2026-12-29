<?php

namespace App\Modules\BrickSales\Tests;

use App\Modules\AccountSecurity\Support\AccountDeletion;
use App\Modules\BrickGoods\Support\Classes;
use App\Modules\BrickGoods\Support\Sortings;
use App\Modules\BrickGoods\Tests\BrickYard;
use App\Modules\BrickSales\Models\BrickSale;
use App\Modules\BrickSales\Support\BrickSales;
use App\Modules\Sales\Support\SalesService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/** M72.04 The pages of selling: a truck in Bangla digits, the paper of the driver, English, rights, without the part "বিক্রি". Added by hand (batch 43). */
class BrickSalePagesTest extends TestCase
{
    use BrickYard, RefreshDatabase;

    private function begin(): void
    {
        $this->yard();
        Classes::change($this->business, $this->class['one'], ['grade' => 'one', 'rate' => '12500']);
        $this->sorted(['one' => 5000, 'two' => 2000]);
    }

    /** @param array<string, mixed> $more @return array<string, mixed> */
    private function form(array $more = []): array
    {
        return $more + ['form_key' => (string) Str::uuid(), 'day' => '২০২৭-০১-১৫', 'unit' => 'thousand', 'pay' => 'due', 'new_party_name' => 'করিম সাহেব', 'new_party_mobile' => '০১৭১১৯৯৯৮৮৮', 'truck' => 'ঢাকা মেট্রো ট ১১', 'driver' => 'রফিক', 'place' => 'শ্রীপুর বাজার', 'hire' => '১,৫০০', 'rows' => [(string) $this->class['one']->id => ['qty' => '২.৫', 'rate' => '১২,৫০০'], (string) $this->class['two']->id => ['qty' => '', 'rate' => '9000']]];
    }

    public function test_a_truck_in_bangla_digits_and_its_papers(): void
    {
        $this->begin();
        $this->cleanYard($this->get(route('panel.brick_sales.index')))->assertSee(__('brick_sales.none'));
        $this->cleanYard($this->get(route('panel.brick_sales.create')))->assertSee('rows['.$this->class['one']->id.'][qty]', false)->assertSee('১২৫০০')->assertSee('৫ হাজার');
        $this->post(route('panel.brick_sales.store'), $this->form(['driver' => 'রফিক ০১৭১১৯৯৯৮৮৮']))->assertSessionHasErrors('driver');
        $this->post(route('panel.brick_sales.store'), $this->form(['rows' => []]))->assertSessionHasErrors('rows');
        $this->post(route('panel.brick_sales.store'), $this->form(['unit' => 'piece']))->assertSessionHasErrors('rows.'.$this->class['one']->id.'.qty');
        $this->post(route('panel.brick_sales.store'), $this->form(['unit' => 'piece', 'rows' => [(string) $this->class['one']->id => ['qty' => '৯০০০', 'rate' => '1']]]))->assertRedirect()->assertSessionHas('error');
        $this->post(route('panel.brick_sales.store'), $this->form())->assertSessionHasNoErrors();
        $sale = BrickSale::query()->sole();
        $this->assertSame([3275000, 2500], [(int) $sale->voucher->due_paisa, $this->stock('one')]);
        $this->cleanYard($this->get(route('panel.brick_sales.show', $sale)))->assertSee('করিম সাহেব')->assertSee('২,৫০০')->assertSee('৳৩২,৭৫০')->assertSee('রফিক')->assertSee(route('panel.sales.show', $sale->voucher_id))->assertSee(route('panel.sale_returns.create', ['sale' => $sale->voucher_id]));
        $this->get(route('panel.sale_returns.create', ['sale' => $sale->voucher_id]))->assertOk();
        $this->get(route('panel.sales.memo', $sale->voucher_id))->assertOk();
        $slip = $this->cleanYard($this->get(route('panel.brick_sales.slip', $sale)))->assertSee('১ নম্বর')->assertSee('রফিক')->assertSee('শ্রীপুর বাজার')->assertSee('২৫০০')->assertDontSee('৳')->assertDontSee('১২,৫০০')->assertDontSee('1711999888')->assertDontSee('১৭১১৯৯৯৮৮৮');
        $this->assertStringNotContainsString('৩২', strip_tags((string) strstr((string) $slip->getContent(), '<body')));
        $this->cleanYard($this->get(route('panel.brick_sales.index')))->assertSee('করিম সাহেব')->assertSee('১ নম্বর');
        // The list of buyers carries no mobile; money ahead shows.
        SalesService::createCollection($this->business, ['party_id' => $sale->voucher->party_id, 'voucher_date' => '2027-01-16', 'payments' => [['account_id' => $this->cash(), 'amount' => '40000']]], (string) $this->user->id);
        $this->get(route('panel.brick_sales.create'))->assertOk()->assertSee('৭,২৫০')->assertSee('use_advance', false)->assertDontSee('1711999888')->assertDontSee('১৭১১৯৯৯৮৮৮');

        foreach (['class', 'month', 'buyer'] as $by) {
            $this->cleanYard($this->get(route('panel.brick_sales.report', ['by' => $by])))->assertSee('৳৩১,২৫০')->assertSee('৳১২,৫০০');
            $this->get(route('panel.brick_sales.report', ['by' => $by, 'export' => 'xlsx']))->assertOk();
        }
        $this->get(route('panel.brick_sales.report', ['export' => 'pdf']))->assertOk();
        SalesService::reverseSale($sale->voucher, 'written on the wrong day', (string) $this->user->id);
        $this->cleanYard($this->get(route('panel.brick_sales.show', $sale)))->assertSee(__('brick_sales.taken_back'));
        $this->get(route('panel.brick_sales.slip', $sale))->assertSee(__('brick_sales.slip.cancelled'));
        $this->assertSame(5000, $this->stock('one'));
    }

    public function test_english(): void
    {
        $this->begin();
        $this->english(route('panel.brick_sales.index'));
        $this->english(route('panel.brick_sales.create'));
        $this->post(route('panel.brick_sales.store'), $this->form(['new_party_name' => 'Karim', 'truck' => 'DM 11', 'driver' => 'Rafiq', 'place' => 'Sreepur', 'words' => 'by night']))->assertSessionHasNoErrors();
        $sale = BrickSale::query()->sole();

        foreach ([route('panel.brick_sales.index'), route('panel.brick_sales.report', ['by' => 'buyer']), route('panel.brick_sales.report', ['by' => 'month'])] as $url) {
            $this->english($url);
        }

        // The name of the service on the bill is that of the goods list.
        $this->withSession(['locale' => 'en'])->get(route('panel.brick_sales.show', $sale))->assertOk()->assertSee('2,500 bricks at');
        $this->salesOff();
        $this->english(route('panel.brick_sales.index'));
    }

    public function test_without_the_part_sales_the_pages_open_and_say_so(): void
    {
        $this->begin();
        $this->salesOff();
        $this->cleanYard($this->get(route('panel.brick_sales.index')))->assertSee(__('brick_sales.off'))->assertSee(route('panel.modules.index'));
        $this->cleanYard($this->get(route('panel.brick_sales.report')))->assertSee(__('brick_sales.off'));
        $this->get(route('panel.brick_sales.create'))->assertRedirect(route('panel.brick_sales.index'));
        $this->post(route('panel.brick_sales.store'), $this->form())->assertSessionHas('error');
        $this->get(route('panel.brick_goods.index'))->assertOk()->assertSee(__('brick_sales.off'))->assertDontSee(route('panel.brick_sales.create'));
        $this->assertSame(0, BrickSale::query()->count());
    }

    public function test_rights_cost_and_another_kiln(): void
    {
        $this->begin();
        $this->post(route('panel.brick_sales.store'), $this->form())->assertSessionHasNoErrors();
        $sale = BrickSale::query()->sole();
        $this->get(route('panel.brick_sales.report'))->assertSee(__('brick_sales.columns.left'))->assertSee('৳১২,৫০০');
        $this->only(['core.sales.sale.view']);
        $this->get(route('panel.brick_sales.report'))->assertOk()->assertDontSee(__('brick_sales.columns.left'))->assertDontSee(__('brick_sales.columns.cost'))->assertDontSee('১৮,৭৫০');
        $this->get(route('panel.brick_sales.show', $sale))->assertOk()->assertDontSee(route('panel.sale_returns.create', ['sale' => $sale->voucher_id]));
        $this->get(route('panel.brick_sales.create'))->assertForbidden();
        $this->post(route('panel.brick_sales.store'), $this->form())->assertForbidden();
        $this->only(['commerce.brick.stock.view']);
        $this->get(route('panel.brick_sales.index'))->assertForbidden();
        // Who may not add people does not add a buyer: a sale on credit needs one that is there.
        $this->only(['core.sales.sale.view', 'core.sales.sale.create']);
        $this->post(route('panel.brick_sales.store'), $this->form())->assertSessionHasErrors('party_id');
        // The discount of a role is that of the common sales; its refusal stands beside the field of this form.
        $this->post(route('panel.brick_sales.store'), $this->form(['pay' => 'now', 'discount' => '20000']))->assertSessionHasErrors('discount')->assertSessionHas('error');
        $this->assertSame(1, BrickSale::query()->count());

        [$other, $kiln] = $this->owner('brick');
        $this->modulesOn(['M72', 'M09', 'M12', 'M41'], $kiln);
        $this->actingAs($other);
        $this->freshAccess();
        $this->get(route('panel.brick_sales.show', $sale))->assertNotFound();
        $this->get(route('panel.brick_sales.slip', $sale))->assertNotFound();
        $this->post(route('panel.brick_sales.store'), $this->form(['party_id' => $sale->voucher->party_id]))->assertSessionHasErrors('party_id');
    }

    public function test_words_go_with_the_account(): void
    {
        $this->begin();
        $this->sorted(['one' => 5], ['words' => 'from the east side']);
        $this->post(route('panel.brick_sales.store'), $this->form())->assertSessionHasNoErrors();
        BrickSales::forget((string) $this->user->id);
        $this->assertNotNull(BrickSale::query()->sole()->truck, 'an open kiln keeps them');
        DB::table('businesses')->where('id', $this->business->id)->update(['status' => 'closed']);
        BrickSales::forget((string) $this->user->id);
        Sortings::forget((string) $this->user->id);
        $this->assertSame([null, null, null], array_values(BrickSale::query()->withoutGlobalScopes()->sole()->only(['truck', 'driver', 'place'])));
        $this->assertSame(0, DB::table('brick_sortings')->whereNotNull('words')->count());
        $this->assertStringContainsString('BrickSales::forget', (string) file_get_contents((string) (new \ReflectionClass(AccountDeletion::class))->getFileName()));
    }
}
