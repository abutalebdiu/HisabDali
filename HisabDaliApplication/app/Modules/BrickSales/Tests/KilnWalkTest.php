<?php

namespace App\Modules\BrickSales\Tests;

use App\Modules\BrickCosts\Support\KilnCosts;
use App\Modules\BrickGoods\Models\BrickGood;
use App\Modules\BrickGoods\Support\Sortings;
use App\Modules\BrickGoods\Tests\BrickYard;
use App\Modules\BrickSales\Models\BrickSale;
use App\Modules\BrickSeasons\Models\BrickLot;
use App\Modules\BrickSeasons\Models\BrickOut;
use App\Modules\BrickSeasons\Models\BrickSeason;
use App\Modules\EduStudents\Tests\PageWalk;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/** M72.04, M72.05 A kiln that had a season of batch 42 goes on: old bricks sorted, sold by the truck, some come back, the season ends, the next one begins; through the pages, in Bangla digits. Added by hand (batch 43). */
class KilnWalkTest extends TestCase
{
    use BrickYard, PageWalk, RefreshDatabase;

    /** @param array<string, string> $n grade => as typed @return array<string, string> */
    private function by(array $n): array
    {
        return BrickGood::query()->get()->filter(fn (BrickGood $g) => isset($n[$g->grade]))->mapWithKeys(fn (BrickGood $g) => [(string) $g->id => $n[$g->grade]])->all();
    }

    public function test_from_an_old_season_to_the_next_one(): void
    {
        // As batch 42 left it: a season with ready bricks and costs, no classes.
        $this->yard(40000);
        DB::table('brick_goods')->delete();
        $this->get(route('panel.brick_seasons.show', $this->now))->assertOk()->assertSee('৮,০০০');
        $before = KilnCosts::season($this->business, $this->now)['ready'];
        $this->post(route('panel.brick_goods.usual'))->assertSessionHasNoErrors()->assertRedirect();
        $this->post(route('panel.brick_goods.usual'))->assertSessionHasNoErrors();
        $this->assertSame(4, BrickGood::query()->count());
        $this->classes();
        $one = $this->class['one'];
        $this->put(route('panel.brick_goods.update', $one), ['grade' => 'one', 'word' => '', 'rate' => '১২,৫০০', 'sort' => '১'])->assertSessionHasNoErrors();

        // Too many: refused, what was typed stays; then right, sent twice.
        $form = ['form_key' => (string) Str::uuid(), 'season' => (string) $this->now->id, 'day' => '২০২৭-০১-১৪', 'classes' => $this->by(['one' => '৭,০০০', 'two' => '২,০০০', 'picket' => '', 'broken' => '৫০০']), 'words' => ''];
        $at = route('panel.brick_goods.sort');
        $this->from($at)->post(route('panel.brick_goods.sort.store'), $form)->assertSessionHasErrors('classes')->assertRedirect($at);
        $this->get($at)->assertOk()->assertSee('৭,০০০')->assertSee('২,০০০');
        $form['classes'] = $this->by(['one' => '৫,০০০', 'two' => '২,০০০', 'broken' => '৫০০']);
        $this->post(route('panel.brick_goods.sort.store'), $form)->assertSessionHasNoErrors();
        $this->post(route('panel.brick_goods.sort.store'), $form)->assertSessionHasNoErrors();
        $this->assertSame([5000, 2000, 500], [$this->stock('one'), $this->stock('two'), $this->stock('broken')]);
        $this->assertSame(['good' => 1000, 'broken' => 500], Sortings::waiting($this->now->refresh()));
        $this->assertSame($before, KilnCosts::season($this->business, $this->now)['ready'], 'a thousand costs the same before and after');

        // The old entry of bricks taken out can not go any more.
        $out = BrickOut::query()->sole();
        $this->post(route('panel.brick_seasons.out.undo', $out), ['undo_id' => (string) $out->id, 'reason' => 'ভুল লেখা'])->assertRedirect();
        $this->assertNull($out->fresh()->undone_at);

        // A truck: two classes, hire, discount, part of the money; the same form twice.
        $sale = ['form_key' => (string) Str::uuid(), 'day' => '২০২৭-০১-১৫', 'unit' => 'thousand', 'rows' => [(string) $one->id => ['qty' => '৩', 'rate' => '১২,৫০০'], (string) $this->class['two']->id => ['qty' => '০.৫', 'rate' => '১০,০০০']],
            'new_party_name' => 'নমুনা ঠিকাদার', 'new_party_mobile' => '০১৭১১৯৯৯৮৮৮', 'truck' => 'ঢাকা মেট্রো ট ১১', 'driver' => 'রফিক', 'place' => 'শ্রীপুর বাজার', 'hire' => '১,৫০০', 'discount' => '৫০০', 'pay' => 'part', 'paid' => '২০,০০০', 'account_id' => $this->cash()];
        $this->post(route('panel.brick_sales.store'), $sale)->assertSessionHasNoErrors()->assertSessionMissing('error');
        $this->post(route('panel.brick_sales.store'), $sale)->assertSessionHasNoErrors();
        $row = BrickSale::query()->sole();
        // 37,500 + 5,000 + 1,500 - 500 = 43,500
        $this->assertSame([4350000, 2350000, 2000, 1500], [(int) $row->voucher->total_paisa, (int) $row->voucher->due_paisa, $this->stock('one'), $this->stock('two')]);

        // Refused when there are not enough: the whole form is still there.
        $page = route('panel.brick_sales.create');
        $this->from($page)->post(route('panel.brick_sales.store'), ['form_key' => (string) Str::uuid(), 'unit' => 'piece', 'rows' => [(string) $one->id => ['qty' => '৯,০০০', 'rate' => '১২,০০০']]] + $sale)->assertRedirect();
        $this->get($page)->assertOk()->assertSee('৯,০০০')->assertSee('১২,০০০')->assertSee('রফিক')->assertSee('শ্রীপুর বাজার')->assertSee('১,৫০০');
        $this->assertSame(1, BrickSale::query()->count());

        // 1,000 of number 1 come back through the common page.
        $this->get(route('panel.sale_returns.create', ['sale' => $row->voucher_id]))->assertOk();
        $line = DB::table('voucher_lines')->where('voucher_id', $row->voucher_id)->where('item_id', $one->item_id)->sole();
        $this->post(route('panel.sales.return_store', $row->voucher_id), ['sale_id' => $row->voucher_id, 'voucher_date' => '2027-01-16', 'return_reason' => 'ভাঙা ছিল না, বেশি গেছে', 'lines' => [$line->id => ['qty' => '১']], 'refunds' => []])->assertSessionHasNoErrors()->assertSessionMissing('error');
        $this->assertSame(3000, $this->stock('one'));
        $this->get(route('panel.brick_sales.show', $row))->assertOk()->assertSee('ফেরত');
        $report = $this->get(route('panel.brick_sales.report', ['by' => 'class']))->assertOk();
        $report->assertSee('২,৫০০');

        // The season ends; what waits can still be sorted; the next one begins with nothing waiting, the store keeps its bricks.
        $this->post(route('panel.brick_seasons.close', $this->now), ['reason' => 'মাঠে যা আছে নষ্ট'])->assertSessionHasNoErrors();
        $this->assertSame(BrickSeason::CLOSED, $this->now->fresh()->state);
        $this->post(route('panel.brick_seasons.store'), ['form_key' => (string) Str::uuid(), 'name' => '২০২৭ শীত', 'starts_on' => '২০২৭-০১-১৬', 'ends_on' => '', 'note' => ''])->assertSessionHasNoErrors();
        $new = BrickSeason::query()->where('name', 'like', '%শীত%')->sole();
        $new->isRunning() || $this->post(route('panel.brick_seasons.start', $new))->assertSessionHasNoErrors();
        $this->get(route('panel.brick_goods.index'))->assertOk()->assertSee('৩,০০০');
        $this->get(route('panel.brick_goods.sort', ['season' => $this->now->id]))->assertOk()->assertSee('১,০০০');
        $this->post(route('panel.brick_goods.sort.store'), ['form_key' => (string) Str::uuid(), 'day' => '2027-01-16', 'classes' => $this->by(['picket' => '১০০০'])] + $form)->assertSessionHasNoErrors();
        $this->assertSame(['good' => 0, 'broken' => 500], Sortings::waiting($this->now->refresh()));

        // Out of a round of the new season, classes in the same press.
        $this->post(route('panel.brick_seasons.raw.store'), ['form_key' => (string) Str::uuid(), 'day' => '২০২৭-০১-১৬', 'kind' => 'made', 'qty' => '৫,০০০'])->assertSessionHasNoErrors()->assertSessionMissing('error');
        $this->post(route('panel.brick_seasons.load.store'), ['form_key' => (string) Str::uuid(), 'day' => '২০২৭-০১-১৬', 'number' => '১', 'qty' => '৪,০০০'])->assertSessionHasNoErrors()->assertSessionMissing('error');
        $lot = BrickLot::query()->where('season_id', $new->id)->sole();
        $press = ['form_key' => (string) Str::uuid(), 'day' => '২০২৭-০১-১৬', 'lot' => (string) $lot->id, 'good' => '৩,০০০', 'broken' => '১০০', 'classes' => $this->by(['one' => '৩,০০০'])];
        $this->post(route('panel.brick_seasons.out.store'), $press)->assertSessionHasNoErrors()->assertSessionMissing('error');
        $this->post(route('panel.brick_seasons.out.store'), $press)->assertSessionHasNoErrors();
        $this->assertSame([6000, ['good' => 0, 'broken' => 100]], [$this->stock('one'), Sortings::waiting($new->refresh())]);
    }

    public function test_every_link_and_button_of_a_kiln_with_and_without_sales(): void
    {
        $this->yard();
        $this->sorted(['one' => 5000, 'two' => 2000]);
        $rows = [(string) $this->class['one']->id => ['qty' => '1000', 'rate' => '12000']];
        $this->post(route('panel.brick_sales.store'), ['form_key' => (string) Str::uuid(), 'day' => '2027-01-15', 'unit' => 'piece', 'rows' => $rows, 'pay' => 'due', 'new_party_name' => 'Sample Buyer', 'truck' => 'Truck One', 'driver' => 'Rafiq', 'place' => 'Bazar'])->assertSessionHasNoErrors()->assertSessionMissing('error');
        $starts = array_map(fn (string $r) => route($r), ['panel.home', 'panel.brick_goods.index', 'panel.brick_goods.sortings', 'panel.brick_sales.index', 'panel.brick_sales.report', 'panel.licences.index', 'panel.brick_seasons.index', 'panel.brick_costs.report']);
        $names = [$this->business->name, $this->user->name, 'Sample Buyer', 'Truck One', 'Rafiq', 'Bazar'];
        $faults = [];

        foreach (['bn', 'en'] as $lang) {
            $this->business->forceFill(['settings' => ['document_language' => $lang] + (array) $this->business->fresh()->settings])->save();
            $walk = $this->walkPages($starts, '#^/panel/(brick_|licences)#', $lang, $names, 200);
            $this->assertGreaterThan(20, $walk['pages']);
            $faults[$lang] = $walk['faults'];
        }

        $this->business->forceFill(['settings' => ['document_language' => 'bn'] + (array) $this->business->fresh()->settings])->save();
        $this->salesOff();
        $faults['no sales'] = $this->walkPages($starts, '#^/panel(/(brick_|licences)|$)#', 'bn', $names, 160)['faults'];
        $this->assertSame([], array_filter($faults));
    }

    public function test_odd_values_in_every_new_form_of_a_kiln(): void
    {
        $this->yard();
        $this->sorted(['one' => 5000]);
        $r = fn (string $name, mixed $with = []) => route('panel.'.$name, $with);
        $this->assertSame([], $this->sendOddForms([$r('brick_goods.index'), $r('brick_goods.create'), $r('brick_goods.edit', $this->class['one']), $r('brick_goods.sort'), $r('brick_goods.sortings'), $r('brick_sales.index'), $r('brick_sales.create'), $r('brick_sales.report'), $r('brick_seasons.out'), $r('licences.index')]));
    }

    private function asks(string $url): int
    {
        DB::flushQueryLog();
        DB::enableQueryLog();
        $this->get($url)->assertOk();
        $n = count(DB::getQueryLog());
        DB::disableQueryLog();

        return $n;
    }

    public function test_many_trucks_take_no_more_questions_and_the_staff_opens_what_it_sees(): void
    {
        $this->yard();
        $sell = function (int $n): void {
            for ($i = 0; $i < $n; $i++) {
                $this->sorted(['one' => 100]);
                $this->post(route('panel.brick_sales.store'), ['form_key' => (string) Str::uuid(), 'day' => '2027-01-15', 'unit' => 'piece', 'rows' => [(string) $this->class['one']->id => ['qty' => '50', 'rate' => '12000']], 'pay' => 'due', 'new_party_name' => 'ক্রেতা '.str_repeat('ক', 1 + BrickSale::query()->count())])->assertSessionHasNoErrors()->assertSessionMissing('error');
            }
        };
        $sell(3);
        $pages = array_map(fn (string $r) => route('panel.'.$r), ['goods' => 'brick_goods.index', 'sortings' => 'brick_goods.sortings', 'sales' => 'brick_sales.index', 'new' => 'brick_sales.create', 'report' => 'brick_sales.report', 'home' => 'home']);
        array_map($this->asks(...), $pages);
        $few = array_map($this->asks(...), $pages);
        $sell(40);
        $many = array_map($this->asks(...), $pages);
        $this->assertSame([], array_filter(array_map(fn (int $a, int $b) => $b > $a + 3 ? $a.' => '.$b : null, $few, $many)));
        $this->assertLessThan(43, $this->get($pages['sales'])->viewData('sales')?->count() ?? 0);
        $faults = [];

        foreach (['data_entry', 'manager', 'viewer'] as $role) {
            $this->signInStaff($this->business, $role);
            $this->freshAccess();
            $faults[$role] = array_values(array_filter($this->walkPages([route('panel.home')], '#^/panel(/(brick_|licences)|$)#', 'bn', most: 110)['faults'], fn (string $f) => ! str_contains($f, 'English on a Bangla') && ! str_contains($f, 'a field without') && ! str_contains($f, 'same id')));
        }

        $this->assertSame([], array_filter($faults));
    }
}
