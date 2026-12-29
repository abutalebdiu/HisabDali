<?php

namespace App\Modules\BakeDays\Tests;

use App\Modules\BakeDays\Support\Shelf;
use App\Modules\BakeDays\Support\ShelfNews;
use App\Modules\BakeGoods\Support\BakeBook;
use App\Modules\BakeGoods\Tests\BakeSetup;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** M67.02 Shelf life: what is there is of the newest batches, the last day, throwing away, the label, one notice in the morning. Added by hand (batch 40). */
class ShelfTest extends TestCase
{
    use BakeSetup, RefreshDatabase;

    /** Rasgulla keeps 2 days: 10 made on the 11th, 20 on the 12th, 5 today; 12 went out. */
    private function shelf(): void
    {
        $this->stock('sugar', 100, 12800);
        $this->recipe('rasgulla', '100', ['sugar' => ['1', 'kg']]);
        $this->bake('rasgulla', 10, [], '2027-01-11');
        $this->bake('rasgulla', 20, [], '2027-01-12');
        $this->bake('rasgulla', 5);
        $this->out(2);
    }

    private function out(float $qty): void
    {
        $item = \App\Modules\Items\Models\Item::query()->withoutGlobalScope('business')->findOrFail($this->goods['rasgulla']);
        \App\Modules\Stock\Support\Adjustments::create($this->business, 'adjust_out', ['item_id' => $item->id, 'store_id' => (string) $this->store()->id, 'qty' => (string) $qty, 'unit_id' => (string) $item->base_unit_id, 'reason' => 'Went out', 'date' => '2027-01-14'], userId: (string) $this->user->id);
    }

    public function test_what_is_there_is_of_the_newest_batches(): void
    {
        $this->shelf();
        $r = Shelf::of($this->business, (string) $this->store()->id);
        $this->assertSame([[['2027-01-14', 5000, '2027-01-16', 'good'], ['2027-01-12', 20000, '2027-01-14', 'last'], ['2027-01-11', 8000, '2027-01-13', 'past']], 8000, 'past'], [array_map(fn (array $p) => array_values($p), $r[0]['parts']), $r[0]['past'], $r[0]['state']]);
        $this->out(10);
        $r = Shelf::of($this->business, (string) $this->store()->id);
        $this->assertSame([[5000, 18000], 0, 'last'], [array_column($r[0]['parts'], 'qty'), $r[0]['past'], $r[0]['state']]);
        $this->stock('sandesh', 3, 900);
        $r = Shelf::of($this->business, (string) $this->store()->id);
        $this->assertSame(['unknown', null], [$r[1]['state'], $r[1]['parts'][0]['day']]);
        $this->assertSame(['past' => 0, 'last' => 1], Shelf::counts($this->business, (string) $this->store()->id));
        // "Today only".
        BakeBook::change(BakeBook::find($this->business, $this->goods['rasgulla']), ['kind' => 'made', 'shelf_days' => 0]);
        $this->assertSame(18000, Shelf::of($this->business, (string) $this->store()->id)[0]['past']);
    }

    public function test_the_page_fills_in_what_to_throw_away_and_writes_nothing_by_itself(): void
    {
        $this->shelf();
        $this->asMember($this->user, $this->business);
        $this->clean($this->get(route('panel.bake_days.shelf')))->assertSee('মেয়াদ পেরিয়েছে')->assertSee('আন্দাজ')->assertSee('নিরাপদ খাদ্য আইন')->assertSee(route('panel.bake_days.index', ['throw' => 1]));
        $page = $this->clean($this->get(route('panel.bake_days.index', ['throw' => 1])));
        $page->assertSee('value="২৫"', false)->assertSee('value="stale" checked', false);
        $this->assertSame(33000, $this->held('rasgulla')[0]);
    }

    public function test_the_label_has_the_three_days(): void
    {
        $this->asMember($this->user, $this->business);
        $page = $this->clean($this->get(route('panel.bake_days.label', ['item' => $this->goods['rasgulla'], 'day' => '2027-01-12', 'packed' => '2027-01-13', 'n' => '৩'])));
        $page->assertSee('তৈরি: ১২-০১-২০২৭')->assertSee('প্যাক: ১৩-০১-২০২৭')->assertSee('শেষ তারিখ: ১৪-০১-২০২৭');
        $this->assertSame(3, substr_count((string) $page->getContent(), '<div class="label">'));
        // No days written: no last date, and it is said.
        $this->clean($this->get(route('panel.bake_days.label', ['item' => $this->goods['sandesh'], 'n' => '900', 'day' => ['x']])))->assertDontSee('শেষ তারিখ:')->assertSee('শেষ তারিখ ছাপা হয়নি');
        $this->get(route('panel.bake_days.label', $this->goods['flour']))->assertNotFound();
        $this->withSession(['locale' => 'en'])->get(route('panel.bake_days.label', $this->goods['rasgulla']))->assertOk()->assertSee('Best before');
    }

    public function test_one_notice_in_the_morning_with_a_number_and_no_names(): void
    {
        $this->shelf();
        $this->assertSame(0, ShelfNews::run());
        $this->clockAt('2027-01-15 08:24');
        $this->assertSame(1, ShelfNews::run());
        $this->assertSame(0, ShelfNews::run());
        $rows = DB::table('notifications')->where('channel', 'in_app')->get()->filter(fn ($n) => str_contains(json_encode($n), 'bakery.shelf'));
        $this->assertCount(1, $rows);
        $this->assertStringNotContainsString('Rasgulla', json_encode($rows->first()));

        DB::table('business_modules')->where('business_id', $this->business->id)->where('module', 'M67')->update(['enabled' => false]);
        $this->clockAt('2027-01-16 08:24');
        $this->assertSame(0, ShelfNews::run());
    }
}
