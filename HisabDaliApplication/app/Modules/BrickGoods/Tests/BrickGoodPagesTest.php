<?php

namespace App\Modules\BrickGoods\Tests;

use App\Modules\BrickGoods\Models\BrickGood;
use App\Modules\BrickGoods\Models\BrickSorting;
use App\Modules\BrickGoods\Support\GoodsSettings;
use App\Modules\Home\Tests\Ids;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

/** M72.04 The pages of classes and sorting: Bangla digits, English, rights, another kiln, no cost for who may not see it. Added by hand (batch 43). */
class BrickGoodPagesTest extends TestCase
{
    use BrickYard, RefreshDatabase;

    public function test_from_the_first_class_to_the_stock_in_bangla_digits(): void
    {
        $this->actingAs($this->user);
        $this->cleanYard($this->get(route('panel.brick_goods.index')))->assertSee(__('brick_goods.none.classes'))->assertDontSee(__('brick_sales.off'));
        $this->salesOff();
        $this->cleanYard($this->get(route('panel.brick_goods.index')))->assertSee(__('brick_sales.off'))->assertSee(route('panel.modules.index'));
        $this->get(route('panel.brick_goods.sort'))->assertRedirect(route('panel.brick_seasons.index'));
        $this->post(route('panel.brick_goods.usual'))->assertSessionHasNoErrors()->assertRedirect(route('panel.brick_goods.index'));
        $this->assertSame([null, null, null, null], BrickGood::query()->with('item')->get()->map(fn (BrickGood $g) => $g->rate())->all(), 'no price is proposed');
        $this->cleanYard($this->get(route('panel.brick_goods.index')))->assertSee('পিকেট')->assertSee(__('brick_goods.none.season'));
    }

    public function test_the_forms(): void
    {
        $this->yard();
        $one = $this->class['one'];
        $this->cleanYard($this->get(route('panel.brick_goods.index')))->assertSee('৮,০০০')->assertSee(route('panel.brick_goods.edit', $one));
        $this->cleanYard($this->get(route('panel.brick_goods.edit', $one)));
        $this->put(route('panel.brick_goods.update', $one), ['grade' => 'one', 'rate' => '১২,৫০০'])->assertSessionHasNoErrors()->assertRedirect(route('panel.brick_goods.index'));
        $this->assertSame(1250000, $one->fresh()->rate());
        $this->post(route('panel.brick_goods.store'), ['grade' => 'other'])->assertSessionHasErrors('word');
        $this->post(route('panel.brick_goods.store'), ['grade' => 'other', 'word' => 'অটো ইট'])->assertSessionHasNoErrors();

        $form = ['form_key' => (string) Str::uuid(), 'season' => (string) $this->now->id, 'day' => '২০২৭-০১-১৫', 'classes' => [(string) $one->id => '৫,০০০', (string) $this->class['two']->id => '', (string) $this->class['broken']->id => '০']];
        $this->cleanYard($this->get(route('panel.brick_goods.sort')))->assertSee('classes['.$one->id.']', false);
        $this->post(route('panel.brick_goods.sort.store'), ['classes' => [(string) $one->id => '৯০০০']] + $form)->assertSessionHasErrors('classes');
        $this->post(route('panel.brick_goods.sort.store'), ['classes' => [(string) $one->id => '5.5']] + $form)->assertSessionHasErrors('classes.'.$one->id);
        $this->post(route('panel.brick_goods.sort.store'), $form)->assertSessionHasNoErrors()->assertRedirect(route('panel.brick_goods.index', ['season' => $this->now->id]));
        $this->assertSame(5000, $this->stock('one'));
        $this->cleanYard($this->get(route('panel.brick_goods.index')))->assertSee('৫,০০০')->assertSee('৳২৫,০০০');
        $row = BrickSorting::query()->sole();
        $this->cleanYard($this->get(route('panel.brick_goods.sortings')))->assertSee(route('panel.brick_goods.sort.undo', $row));
        $this->post(route('panel.brick_goods.sort.undo', $row), [])->assertSessionHas('error');
        $this->post(route('panel.brick_goods.sort.undo', $row), ['reason' => 'ভুল শ্রেণি'])->assertSessionHasNoErrors();
        $this->cleanYard($this->get(route('panel.brick_goods.sortings')))->assertSee('ভুল শ্রেণি');
        $this->post(route('panel.brick_goods.worth'), ['worth' => '৬,৫০০'])->assertSessionHasNoErrors();
        $this->assertSame(650000, GoodsSettings::ownWorth($this->business->fresh()));
        $this->post(route('panel.brick_goods.worth'), ['worth' => ''])->assertSessionHasNoErrors();
        $this->assertNull(GoodsSettings::ownWorth($this->business->fresh()));

        // The form of taking out, with the classes and as it always was.
        $out = ['lot' => (string) $this->lot->id, 'day' => '2027-01-15', 'good' => '২০০', 'broken' => ''];
        $this->cleanYard($this->get(route('panel.brick_seasons.out')))->assertSee('classes['.$one->id.']', false)->assertSee(__('brick_goods.help.out'));
        $this->post(route('panel.brick_seasons.out.store'), $out + ['form_key' => (string) Str::uuid(), 'classes' => [(string) $one->id => '১৫০']])->assertSessionHasNoErrors();
        $this->post(route('panel.brick_seasons.out.store'), $out + ['form_key' => (string) Str::uuid()])->assertSessionHasNoErrors();
        $this->assertSame(150, $this->stock('one'));
        $this->cleanYard($this->get(route('panel.brick_seasons.show', $this->now)))->assertSee('৮,২৫০');
    }

    public function test_english(): void
    {
        $this->yard();
        $this->sorted(['one' => 10, 'broken' => 5]);

        foreach (['panel.brick_goods.index', 'panel.brick_goods.create', 'panel.brick_goods.sort', 'panel.brick_goods.sortings', 'panel.brick_seasons.out'] as $route) {
            $this->english(route($route));
        }

        $this->english(route('panel.brick_goods.edit', $this->class['one']));
        $this->english(route('panel.brick_costs.report'));
        $this->english(route('panel.brick_seasons.show', $this->now));
    }

    public function test_rights_no_cost_and_another_kiln(): void
    {
        $this->yard();
        $row = $this->sorted(['one' => 3000]);
        $this->only(['commerce.brick.stock.view', 'commerce.brick.stock.record', 'core.ledger.voucher.view']);
        $page = $this->get(route('panel.brick_goods.index'))->assertOk()->assertSee('৩,০০০')->assertDontSee('১৫,০০০')->assertDontSee('২৫,০০০')->assertDontSee(__('brick_goods.worth.title'))->assertDontSee(route('panel.brick_goods.create'));
        $this->assertStringNotContainsString('15000', Ids::without((string) $page->getContent()));
        $this->get(route('panel.brick_goods.sortings'))->assertOk()->assertDontSee('১৫,০০০')->assertDontSee(route('panel.brick_goods.sort.undo', $row));
        $this->get(route('panel.vouchers.show', $row->voucher_id))->assertDontSee('১৫,০০০');
        $this->get(route('panel.brick_goods.sort'))->assertOk();
        $this->post(route('panel.brick_goods.sort.undo', $row), ['reason' => 'wrong'])->assertForbidden();
        $this->post(route('panel.brick_goods.worth'), ['worth' => '5'])->assertForbidden();
        $this->post(route('panel.brick_goods.usual'))->assertForbidden();
        // Who may set classes but not see costs does not set the worth either.
        $this->only(['commerce.brick.stock.view', 'commerce.brick.stock.manage']);
        $this->post(route('panel.brick_goods.worth'), ['worth' => '5'])->assertForbidden();
        $this->get(route('panel.brick_goods.sort'))->assertForbidden();
        // Taking out without the right to the stock: the classes are not asked and not taken.
        $this->only(['commerce.brick.season.view', 'commerce.brick.season.record']);
        $this->get(route('panel.brick_seasons.out'))->assertOk()->assertDontSee('classes[');
        $this->post(route('panel.brick_seasons.out.store'), ['form_key' => (string) Str::uuid(), 'lot' => (string) $this->lot->id, 'day' => '2027-01-15', 'good' => '10', 'classes' => [(string) $this->class['one']->id => '10']])->assertSessionHasNoErrors();
        $this->assertSame(3000, $this->stock('one'));
        $this->get(route('panel.brick_goods.index'))->assertForbidden();

        [$other, $kiln] = $this->owner('brick');
        $this->modulesOn(['M72', 'M09', 'M41'], $kiln);
        $this->actingAs($other);
        $this->freshAccess();
        $this->get(route('panel.brick_goods.edit', $this->class['one']))->assertNotFound();
        $this->post(route('panel.brick_goods.sort.undo', $row), ['reason' => 'wrong'])->assertNotFound();
        $this->post(route('panel.brick_goods.sort.store'), ['form_key' => (string) Str::uuid(), 'season' => (string) $this->now->id, 'day' => '2027-01-15', 'classes' => [(string) $this->class['one']->id => '1']])->assertNotFound();
    }
}
