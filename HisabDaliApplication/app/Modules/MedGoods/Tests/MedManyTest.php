<?php

namespace App\Modules\MedGoods\Tests;

use App\Modules\FeedGoods\Models\FeedGood;
use App\Modules\MedGoods\Models\MedDetail;
use App\Modules\MedGoods\Support\UnitPrices;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** M83.01 Many medicines at once: pasted cells or commas, a look first, what is wrong told, what is there left out. Added by hand (batch 46). */
class MedManyTest extends TestCase
{
    use MedSetup;
    use RefreshDatabase;

    public function test_lines_are_looked_at_and_then_added(): void
    {
        $this->med('Sample A');
        $lines = implode("\n", [
            "নাম\tজেনেরিক\tশক্তি\tধরন\tকোম্পানি\tপাতা\tবক্স\tদাম",
            "Sample A\tGeneric A\t500mg\tট্যাবলেট\tMoon Pharma\t১০\t১০\t২০",      // on the list already
            "Sample B\tGeneric B\t২৫০ mg\tCap.\tMoon Pharma\t১৪\t৪\t২৫",
            "Sample B\tGeneric B\t250 mg\tcapsule\tMoon Pharma\t14\t4\t25",     // twice here
            "Sample C\tGeneric C\t100 ml\tসিরাপ\tSun Pharma\t\t\t৪৫.৫০",
            "Sample D\tGeneric D\t5 mg\tcake\t\t10\t\t2",
            "\tGeneric E\t5 mg\ttablet\t\t10\t\t2",
            "Sample F, Generic F, 10 mg, tablet, Moon Pharma, ten, 10, 3",
            'Sample G, "Drug X, Drug Y", 10 mg, tablet, Moon Pharma, 10, 10, 1,250',
            'Sample H',
        ]);
        $page = $this->clean($this->post(route('panel.med_goods.many.look'), ['lines' => $lines, 'per' => 'strip']));
        $page->assertSee('এখনো কিছু রাখা হয়নি')->assertSee('“cake” ধরনটা চেনা যায়নি', false)->assertSee('ওষুধের নাম নেই।')->assertSee('৩ টা ওষুধ যোগ করুন')->assertSee('দামের পরে কিছু রাখবেন না');
        $this->assertSame(1, MedDetail::query()->count());

        $this->post(route('panel.med_goods.many.look'), ['lines' => $lines, 'per' => 'strip', 'save' => '1'])->assertSessionHasNoErrors()->assertRedirect(route('panel.med_goods.many'));
        $this->assertSame(['Sample A', 'Sample B', 'Sample C', 'Sample H'], MedDetail::query()->orderBy('brand')->pluck('brand')->all());
        $b = MedDetail::query()->with('item')->where('brand', 'Sample B')->sole();
        $this->assertSame([14, 4, 'capsule', 179, 2500, 10000], [$b->strip_pieces, $b->box_count, $b->form, ...array_map(fn ($u) => UnitPrices::of($b, $u), MedDetail::UNITS)]);
        $this->assertSame(4550, UnitPrices::of(MedDetail::query()->with('item')->where('brand', 'Sample C')->sole(), 'piece'));
        $this->assertSame(2, FeedGood::query()->whereIn('company_name', ['Moon Pharma', 'Sun Pharma'])->count());
        // Only the lines with something wrong come back.
        $this->get(route('panel.med_goods.many'))->assertOk()->assertSee('cake')->assertSee('Sample G')->assertDontSee('Sample C');

        $this->from(route('panel.med_goods.many'))->post(route('panel.med_goods.many.look'), ['lines' => '', 'per' => 'cup'])->assertSessionHasErrors(['lines', 'per']);
        $this->from(route('panel.med_goods.many'))->post(route('panel.med_goods.many.look'), ['lines' => ['a'], 'per' => 'piece'])->assertSessionHasErrors('lines');
        $this->from(route('panel.med_goods.many'))->post(route('panel.med_goods.many.look'), ['lines' => implode("\n", array_fill(0, 502, 'a')), 'per' => 'piece'])->assertSessionHasErrors('lines');
    }

    public function test_five_hundred_in_one_go(): void
    {
        $lines = implode("\n", array_map(fn (int $i) => "Brand {$i}\tGeneric ".($i % 40)."\t500 mg\ttablet\tMoon Pharma\t10\t10\t2.50", range(1, 500)));
        DB::enableQueryLog();
        $this->post(route('panel.med_goods.many.look'), ['lines' => $lines, 'per' => 'piece', 'save' => '1'])->assertRedirect(route('panel.med_goods.index'));
        // A fixed number for each: nothing that grows with what is on the list already.
        $this->assertLessThan(500 * 26 + 100, count(DB::getQueryLog()));
        DB::disableQueryLog();
        $this->assertSame([500, 500], [MedDetail::query()->count(), FeedGood::query()->where('kind', 'medicine')->count()]);
    }
}
