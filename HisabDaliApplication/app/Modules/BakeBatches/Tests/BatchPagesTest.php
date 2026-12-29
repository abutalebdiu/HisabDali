<?php

namespace App\Modules\BakeBatches\Tests;

use App\Modules\BakeBatches\Models\BakeBatch;
use App\Modules\BakeBatches\Support\Batches;
use App\Modules\BakeGoods\Tests\BakeSetup;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/** M67.02 Pages of what was made: the morning, what was really used, one batch, papers, rights, the secret of a recipe. Added by hand (batch 40). */
class BatchPagesTest extends TestCase
{
    use BakeSetup, RefreshDatabase;

    /** @param array<string, string> $qty @param array<string, mixed> $more @return array<string, mixed> */
    private function form(array $qty, array $more = []): array
    {
        return $more + ['form_key' => (string) Str::uuid(), 'day' => '2027-01-14', 'rows' => array_combine(array_map(fn (string $k) => $this->goods[$k], array_keys($qty)), array_map(fn (string $q) => ['qty' => $q], $qty))];
    }

    public function test_the_morning_page_writes_a_batch_for_each_good_typed(): void
    {
        $this->stock('sugar', 5, 640);
        $this->recipe('sandesh', '1', ['sugar' => ['400', 'gram']]);
        $this->recipe('rasgulla', '100', ['sugar' => ['1', 'kg']]);
        $this->bake('sandesh', 2, [], '2027-01-13');
        $this->asMember($this->user, $this->business);
        $this->clean($this->get(route('panel.bake_batches.index')))->assertSee('আগের দিন ২');

        $form = $this->form(['sandesh' => '১.৫', 'rasgulla' => '']);
        $this->post(route('panel.bake_batches.store'), $form)->assertSessionHasNoErrors()->assertRedirect(route('panel.bake_batches.index'));
        $this->post(route('panel.bake_batches.store'), $form)->assertRedirect();
        $this->assertSame([$this->goods['sandesh'] => 1500], Batches::made($this->business, '2027-01-14', '2027-01-14'));
        $this->clean($this->get(route('panel.bake_batches.index')))->assertSee('এই দিনে লেখা আছে ১.৫');

        $this->post(route('panel.bake_batches.store'), $this->form(['sandesh' => '']))->assertSessionHasErrors('rows');
        $this->post(route('panel.bake_batches.store'), $this->form(['sandesh' => '1'], ['day' => '2027-01-15']))->assertSessionHasErrors('day');
        $this->post(route('panel.bake_batches.store'), $this->form(['sandesh' => '-2']))->assertSessionHasErrors('rows.'.$this->goods['sandesh'].'.qty');
        $this->post(route('panel.bake_batches.store'), $this->form(['sandesh' => '100']))->assertSessionHasErrors('rows.'.$this->goods['sandesh'].'.qty')->assertSessionHas('error', fn (string $m) => str_contains($m, 'Sugar লাগবে ৪০ কেজি'));
        $this->assertSame(2, Batches::query($this->business)->count());
    }

    public function test_what_was_really_used_can_be_put_right_and_is_asked_without_a_recipe(): void
    {
        $this->stock('sugar', 5, 640);
        $this->stock('flour', 5, 300);
        $this->recipe('sandesh', '1', ['sugar' => ['400', 'gram']]);
        $unit = DB::table('units')->pluck('id', 'key');
        $this->asMember($this->user, $this->business);
        $go = $this->post(route('panel.bake_batches.store'), $this->form(['sandesh' => '২', 'rasgulla' => '50']))->assertSessionHasNoErrors();
        $url = $go->headers->get('Location');
        $this->assertStringContainsString('/bake_batches/review', $url);
        $this->assertSame(0, Batches::query($this->business)->count());
        $page = $this->clean($this->get($url))->assertSee('Sandesh, ২ কেজি')->assertSee('value="৮০০"', false)->assertSee('এর রেসিপি নেই');

        $s = $this->goods['sandesh'];
        $r = $this->goods['rasgulla'];
        $lines = fn (array $rasgulla) => ['form_key' => (string) Str::uuid(), 'day' => '2027-01-14', 'rows' => [$s => ['qty' => '2', 'lined' => '1', 'lines' => [['item_id' => $this->goods['sugar'], 'qty' => '৯০০', 'unit_id' => $unit['gram']], ['item_id' => '', 'qty' => '']]], $r => ['qty' => '50', 'lined' => '1', 'lines' => $rasgulla]]];
        $this->from($url)->post(route('panel.bake_batches.store'), $lines([]))->assertRedirect($url)->assertSessionHasErrors('rows.'.$r.'.lines');
        $this->from($url)->post(route('panel.bake_batches.store'), $lines([['item_id' => $this->goods['flour'], 'qty' => '1', 'unit_id' => '']]))->assertSessionHasErrors('rows.'.$r.'.lines.0.unit_id');
        $this->clean($this->get($url))->assertSee('Flour কোন এককে মেপেছেন');
        $this->assertSame(0, Batches::query($this->business)->count());
        $this->post(route('panel.bake_batches.store'), $lines([['item_id' => $this->goods['flour'], 'qty' => '1', 'unit_id' => $unit['kg']]]))->assertSessionHasNoErrors();
        $this->assertSame([4100, 4000], [$this->held('sugar')[0], $this->held('flour')[0]]);

        $this->get(route('panel.bake_batches.review'))->assertRedirect(route('panel.bake_batches.index'));
        $this->get(route('panel.bake_batches.review', ['qty' => ['x' => ['1'], $s => ['2']], 'day' => ['a']]))->assertRedirect();
    }

    public function test_one_batch_the_list_and_the_papers_in_both_languages(): void
    {
        $this->stock('sugar', 5, 640);
        $this->recipe('sandesh', '1', ['sugar' => ['400', 'gram']]);
        $batch = $this->bake('sandesh', 2, ['note' => 'Morning']);
        $this->asMember($this->user, $this->business);
        $this->clean($this->get(route('panel.bake_batches.show', $batch)))->assertSee('৮০০ গ্রাম')->assertSee('৳১০২.৪০')->assertSee('৳৫১.২০');
        $this->clean($this->get(route('panel.bake_batches.list')))->assertSee('Sandesh')->assertSee('৳১০২.৪০');
        $this->clean($this->get(route('panel.bake_batches.print')))->assertSee('Sandesh');
        $this->get(route('panel.bake_batches.export'))->assertOk();
        DB::table('users')->where('id', $this->user->id)->update(['name' => 'Owner']);

        foreach ([route('panel.bake_batches.index'), route('panel.bake_batches.list'), route('panel.bake_batches.show', $batch), route('panel.bake_batches.review', ['qty' => [$this->goods['sandesh'] => '200', $this->goods['rasgulla'] => '3']])] as $url) {
            $this->english($url);
        }

        $this->withSession(['locale' => 'bn'])->post(route('panel.bake_batches.undo', $batch), ['reason' => 'x'])->assertSessionHasErrors('reason');
        $this->post(route('panel.bake_batches.undo', $batch), ['reason' => 'দুইবার লেখা'])->assertSessionHas('success');
        $this->assertSame(BakeBatch::UNDONE, $batch->refresh()->state);
        $this->clean($this->get(route('panel.bake_batches.show', $batch)))->assertSee('দুইবার লেখা')->assertDontSee(route('panel.bake_batches.undo', $batch));
    }

    public function test_who_bakes_but_may_not_read_recipes_learns_nothing_of_them(): void
    {
        $this->stock('sugar', 5, 640);
        $this->recipe('sandesh', '1', ['sugar' => ['417', 'gram']]);
        $batch = $this->bake('sandesh', 1);
        $this->only(['commerce.bakery.batch.view', 'commerce.bakery.batch.record']);

        foreach ([route('panel.bake_batches.index'), route('panel.bake_batches.show', $batch), route('panel.bake_batches.list'), route('panel.bake_batches.review', ['qty' => [$this->goods['sandesh'] => '100']])] as $url) {
            $this->clean($this->get($url))->assertDontSee('৪১৭')->assertDontSee('৪১.৭')->assertDontSee('Secret way')->assertDontSee('৳');
        }

        $this->post(route('panel.bake_batches.store'), $this->form(['sandesh' => '100']))->assertSessionHas('error', fn (string $m) => str_contains($m, 'Sugar') && ! str_contains($m, '৪১'));
        $this->post(route('panel.bake_batches.store'), $this->form(['sandesh' => '1']))->assertSessionHasNoErrors();
        $this->post(route('panel.bake_batches.undo', $batch), ['reason' => 'Written twice'])->assertForbidden();

        // Its paper in the books tells what went into it, so it is not theirs either.
        $this->only(['commerce.bakery.batch.view', 'core.ledger.voucher.view']);
        $this->assertContains($this->get(route('panel.vouchers.show', $batch->voucher_id))->getStatusCode(), [403, 404]);
        $this->only(['commerce.bakery.batch.view']);
        $this->clean($this->get(route('panel.bake_batches.index')))->assertDontSee('name="form_key"', false);
        $this->post(route('panel.bake_batches.store'), $this->form(['sandesh' => '1']))->assertForbidden();
        $this->only(['core.sales.sale.view']);
        $this->get(route('panel.bake_batches.index'))->assertForbidden();
    }

    public function test_another_shop_and_a_shop_without_the_module_see_nothing(): void
    {
        $this->stock('sugar', 5, 640);
        $this->recipe('sandesh', '1', ['sugar' => ['400', 'gram']]);
        $batch = $this->bake('sandesh', 1);
        [$other, $shop] = $this->owner('bakery');
        $this->bakeryOn($shop);
        $this->asMember($other, $shop);
        $this->get(route('panel.bake_batches.show', $batch))->assertNotFound();
        $this->post(route('panel.bake_batches.undo', $batch), ['reason' => 'Written twice'])->assertNotFound();
        $this->post(route('panel.bake_batches.store'), $this->form(['sandesh' => '1']))->assertRedirect(route('panel.bake_batches.review', ['day' => '2027-01-14', 'qty' => [$this->goods['sandesh'] => '1']]));
        $this->get(route('panel.bake_batches.review', ['qty' => [$this->goods['sandesh'] => '1']]))->assertRedirect(route('panel.bake_batches.index'));
        DB::table('business_modules')->where('business_id', $shop->id)->where('module', 'M67')->delete();
        $this->freshAccess();
        $this->assertContains($this->get(route('panel.bake_batches.index'))->getStatusCode(), [403, 404, 302]);
    }

    /** The owner's rule of 29 Dec 2026: the role of a worker comes only with HR (M79). */
    public function test_without_hr_no_maker_is_offered_or_taken(): void
    {
        $this->stock('sugar', 5, 640);
        $this->recipe('sandesh', '1', ['sugar' => ['400', 'gram']]);
        $this->asMember($this->user, $this->business);
        $this->clean($this->get(route('panel.bake_batches.index')))->assertDontSee('name="maker_party_id"', false);
        $this->post(route('panel.bake_batches.store'), $this->form(['sandesh' => '1'], ['maker_party_id' => (string) Str::uuid()]))->assertSessionHas('error');
        $this->assertSame([0, 0], [Batches::query($this->business)->count(), DB::table('party_roles')->where('role_key', 'worker')->count()]);
    }

    public function test_with_hr_one_of_the_staff_is_written_as_maker(): void
    {
        $this->stock('sugar', 5, 640);
        $this->recipe('sandesh', '1', ['sugar' => ['400', 'gram']]);
        DB::table('business_modules')->updateOrInsert(['business_id' => $this->business->id, 'module' => 'M79'], ['id' => (string) Str::uuid(), 'enabled' => true, 'created_at' => now(), 'updated_at' => now()]);
        $this->asMember($this->user, $this->business);
        $maker = \App\Modules\BakerWages\Support\Makers::add($this->business, ['name' => 'Karim']);
        $this->clean($this->get(route('panel.bake_batches.index')))->assertSee('name="maker_party_id"', false)->assertSee('Karim');
        $this->post(route('panel.bake_batches.store'), $this->form(['sandesh' => '1'], ['maker_party_id' => (string) $maker->id]))->assertSessionHasNoErrors();
        $this->assertSame((string) $maker->id, (string) Batches::query($this->business)->value('maker_party_id'));
        $this->clean($this->get(route('panel.bake_batches.index')))->assertSee('Karim');
    }
}
