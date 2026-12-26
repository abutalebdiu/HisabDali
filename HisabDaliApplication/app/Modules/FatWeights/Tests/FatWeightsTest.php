<?php

namespace App\Modules\FatWeights\Tests;

use App\Modules\FatCattle\Tests\FatSetup;
use App\Modules\FatWeights\Support\Weighings;
use App\Modules\FatWeights\Support\Weights;
use App\Modules\FatWeights\Support\WeightSheet;
use App\Modules\Livestock\Models\LivestockRecord;
use App\Modules\Livestock\Models\LivestockUnit;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** M59.03 Weighing: one page, corrections, growth out of what was written, who to look at first, papers. Added by hand (batch 36). */
class FatWeightsTest extends TestCase
{
    use FatSetup;
    use RefreshDatabase;

    private function id(LivestockUnit $u): string
    {
        return (string) $u->id;
    }

    public function test_growth_comes_from_the_first_and_the_last_weight(): void
    {
        $raja = $this->bull('রাজা', ['got_on' => '2026-11-01', 'kg' => 200, 'how' => 'scale']);
        $bare = $this->bull('বাদশা');
        $this->assertSame(['first' => 200.0, 'first_on' => '2026-11-01', 'last' => 200.0, 'last_on' => '2026-11-01', 'days' => 0, 'gain' => null, 'per_day' => null], Weights::many($this->business, [$this->id($raja)])[$this->id($raja)]);
        $this->weigh($raja, 215, '2026-12-01');
        $this->weigh($raja, 230.5, '2026-12-21');
        $this->trade('sale', $raja, ['amount_paisa' => 10000000, 'qty' => '232'], ['done_on' => '2026-12-22']);
        $all = Weights::many($this->business, [$this->id($raja), $this->id($bare)]);
        $this->assertSame(['first' => 200.0, 'first_on' => '2026-11-01', 'last' => 232.0, 'last_on' => '2026-12-22', 'days' => 51, 'gain' => 32.0, 'per_day' => 0.627], $all[$this->id($raja)]);
        $this->assertSame(Weights::NONE, $all[$this->id($bare)]);
        $this->assertSame([], Weights::many($this->business, []));
        // The purchase of the common page tells a weight too, when the animal has none of its own.
        $this->trade('buy', $bare, ['amount_paisa' => 5000000, 'qty' => '150'], ['done_on' => '2026-10-05']);
        $this->assertSame([150.0, '2026-10-05'], [Weights::many($this->business, [$this->id($bare)])[$this->id($bare)]['first'], Weights::many($this->business, [$this->id($bare)])[$this->id($bare)]['first_on']]);
    }

    public function test_one_page_writes_all_and_corrects_in_one_step(): void
    {
        [$a, $b, $goat] = [$this->bull('এক', ['kg' => 150, 'how' => 'scale']), $this->bull('দুই'), $this->bull('ছাগি', ['kind' => 'goat', 'sort' => 'female'])];
        $page = fn (array $rows, array $was, string $day = '2026-12-20', array $more = []) => $this->from(route('panel.fat_weights.index'))->post(route('panel.fat_weights.store'), $more + ['day' => $day, 'how' => 'scale', 'unit' => 'inch', 'rows' => $rows, 'was' => $was]);
        $this->clean($this->get(route('panel.fat_weights.index', ['day' => '2026-12-20'])))->assertSee('আগের ওজন ১৫০ কেজি');
        $page([$a->id => ['kg' => '১৮০.৫'], $b->id => ['girth' => '৬০', 'length' => '৬৬'], $goat->id => ['kg' => '']], [$a->id => '', $b->id => '', $goat->id => ''])->assertSessionHasNoErrors()->assertRedirect();
        $rows = LivestockRecord::query()->standing()->where('kind', 'weight')->get()->keyBy('livestock_unit_id');
        $this->assertCount(2, $rows);
        $this->assertSame([180.5, 'scale', 360.0, 'tape', 60], [(float) $rows[$a->id]->qty, $rows[$a->id]->detail('how'), (float) $rows[$b->id]->qty, $rows[$b->id]->detail('how'), (int) $rows[$b->id]->detail('girth')]);
        // The page as it stands sent again writes nothing.
        $page([$a->id => ['kg' => '180.5'], $b->id => ['kg' => '', 'girth' => '60', 'length' => '66']], [$a->id => '180.5', $b->id => '360'])->assertSessionHas('success', __('fat_weights.done.nothing'));
        // Corrected, and one emptied.
        $page([$a->id => ['kg' => '185'], $b->id => ['kg' => '']], [$a->id => '180.5', $b->id => '360'])->assertSessionHasNoErrors();
        $this->assertSame([185.0], LivestockRecord::query()->standing()->where('kind', 'weight')->pluck('qty')->map(fn ($v) => (float) $v)->all());
        // Somebody else wrote in the meantime.
        $page([$a->id => ['kg' => '190']], [$a->id => '180.5'])->assertSessionHasErrors('rows');
        $this->assertSame('changed', $this->fatRefusal(fn () => Weighings::write($this->business, '2026-12-20', [$this->id($a) => ['kg' => 190.0, 'how' => 'scale', 'girth' => null, 'length' => null]], [$this->id($a) => null], (string) $this->user->id)));
        // What cannot be.
        $page([$goat->id => ['girth' => '30', 'length' => '20']], [])->assertSessionHasErrors('rows.'.$goat->id.'.kg');
        $page([$b->id => ['girth' => '30']], [])->assertSessionHasErrors('rows.'.$b->id.'.length');
        $page([$b->id => ['kg' => '99999']], [])->assertSessionHasErrors('rows.'.$b->id.'.kg');
        $page([$b->id => ['kg' => '100']], [], '2026-12-23')->assertSessionHasErrors('day');
        $this->clean($this->get(route('panel.fat_weights.index', ['day' => '2026-12-20'])));
    }

    public function test_only_who_may_cancel_changes_the_weight_of_another(): void
    {
        $a = $this->bull('এক');
        $this->weigh($a, 180, '2026-12-20');
        $this->only(['agri.livestock.unit.view', 'agri.livestock.record.create']);
        $this->post(route('panel.fat_weights.store'), ['day' => '2026-12-20', 'rows' => [$a->id => ['kg' => '170']], 'was' => [$a->id => '180']])->assertSessionHasErrors('rows');
        $this->post(route('panel.fat_weights.store'), ['day' => '2026-12-21', 'rows' => [$a->id => ['kg' => '181']], 'was' => [$a->id => '']])->assertSessionHasNoErrors();
        $this->post(route('panel.fat_weights.store'), ['day' => '2026-12-21', 'rows' => [$a->id => ['kg' => '182']], 'was' => [$a->id => '181']])->assertSessionHasNoErrors();
        $this->only(['agri.livestock.unit.view']);
        $this->clean($this->get(route('panel.fat_weights.index')))->assertDontSee('name="rows', false);
        $this->post(route('panel.fat_weights.store'), ['day' => '2026-12-21'])->assertForbidden();
        // Animals of another farm are not touched.
        ['business' => $b2] = $this->signInOwner('cattle');
        $this->livestockOn($b2);
        $this->freshAccess();
        $this->post(route('panel.fat_weights.store'), ['day' => '2026-12-21', 'rows' => [$a->id => ['kg' => '99']], 'was' => [$a->id => '']]);
        $this->assertSame([180.0, 182.0], LivestockRecord::query()->withoutGlobalScope('business')->standing()->where('kind', 'weight')->orderBy('done_on')->pluck('qty')->map(fn ($v) => (float) $v)->all());
    }

    public function test_who_lost_weight_or_grew_less_stands_first(): void
    {
        $units = collect(['এক' => 215, 'দুই' => 214, 'তিন' => 203, 'চার' => 195])->map(function (int $kg, string $name) {
            $u = $this->bull($name, ['got_on' => '2026-11-20', 'kg' => 200, 'how' => 'scale']);
            $this->weigh($u, $kg, '2026-12-20');

            return $u;
        });
        $look = Weights::look($units, Weights::series($this->business, $units->map($this->id(...))->values()->all()));
        $this->assertSame([$this->id($units['চার']) => 'less', $this->id($units['তিন']) => 'slow'], array_column(array_map(fn ($l, $id) => ['id' => $id, 'why' => $l['why']], $look, array_keys($look)), 'why', 'id'));
        $this->clean($this->get(route('panel.fat_weights.index')))->assertSeeInOrder([__('fat_weights.look.title'), 'চার', '৫ কেজি কমেছে', 'তিন']);
        // Two animals are too few to compare.
        $two = $units->only(['এক', 'তিন']);
        $this->assertSame([], Weights::look($two, Weights::series($this->business, $two->map($this->id(...))->values()->all())));
    }

    public function test_the_months_the_line_the_tape_and_the_papers(): void
    {
        $u = $this->bull('রাজা', ['got_on' => '2026-10-15', 'kg' => 200, 'how' => 'tape']);
        $this->clean($this->get(route('panel.fat_weights.months')));
        $this->weigh($u, 210, '2026-11-10');
        $this->weigh($u, 214, '2026-11-28');
        $this->weigh($u, 230, '2026-12-20');
        $grid = Weights::months($this->business);
        $this->assertSame([['2026-10', '2026-11', '2026-12'], ['2026-10' => 200.0, '2026-11' => 214.0, '2026-12' => 230.0]], [$grid['months'], $grid['rows'][0]['cells']]);
        $this->clean($this->get(route('panel.fat_weights.months')))->assertSee('২১৪');
        $this->clean($this->get(route('panel.fat_weights.print')))->assertSee('২১৪');
        $this->clean($this->get(route('panel.fat_weights.blank')))->assertSee('রাজা');
        $this->assertStringContainsString('spreadsheet', (string) $this->get(route('panel.fat_weights.export'))->assertOk()->headers->get('content-type'));
        $this->clean($this->get(route('panel.fat_cattle.show', $u)))->assertSee('<polyline', false)->assertSee(__('fat_weights.hows.tape'));
        $line = WeightSheet::line(Weights::series($this->business, [$this->id($u)])[$this->id($u)]);
        $this->assertStringStartsWith('2,36 ', $line);
        $this->assertStringEndsWith(' 98,4', $line);
        $this->clean($this->get(route('panel.fat_weights.tape', ['girth' => '৬০', 'length' => '৬৬'])))->assertSee('আন্দাজ ওজন ৩৬০ কেজি');
        $this->clean($this->get(route('panel.fat_weights.tape', ['girth' => 'x', 'length' => ['a']])))->assertSee(__('fat_weights.errors.tape_both'));
        $this->language('en');

        foreach (['index', 'months', 'tape', 'blank', 'print'] as $page) {
            $this->clean($this->get(route('panel.fat_weights.'.$page)));
        }
    }

    public function test_the_list_asks_a_few_queries_for_many_animals(): void
    {
        foreach (range(1, 3) as $i) {
            $this->weigh($this->bull("গরু $i"), 100 + $i, '2026-12-20');
        }

        $count = function (string $route): int {
            $this->get(route($route));
            DB::enableQueryLog();
            DB::flushQueryLog();
            $this->get(route($route))->assertOk();
            $n = count(DB::getQueryLog());
            DB::disableQueryLog();

            return $n;
        };
        [$few, $fewSheet] = [$count('panel.fat_cattle.index'), $count('panel.fat_weights.index')];

        foreach (range(4, 9) as $i) {
            $this->weigh($this->bull("গরু $i"), 100 + $i, '2026-12-20');
        }

        $this->assertLessThanOrEqual($few + 1, $count('panel.fat_cattle.index'));
        $this->assertLessThanOrEqual($fewSheet + 1, $count('panel.fat_weights.index'));
    }

    /** A weight by tape is an estimate, and every page and paper that shows it says so (batch 36, review). */
    public function test_a_weight_by_tape_is_called_an_estimate_everywhere(): void
    {
        $u = $this->bull('রাজা', ['got_on' => '2026-11-01', 'kg' => 200, 'how' => 'scale']);
        $pages = [route('panel.fat_cattle.index'), route('panel.fat_cattle.show', $u), route('panel.fat_profit.show', $u)];
        foreach ($pages as $page) {
            $this->clean($this->get($page))->assertDontSee('(আন্দাজ)');
        }
        $this->weigh($u, 231, '2026-12-21', 'tape');
        foreach ($pages as $page) {
            $this->clean($this->get($page))->assertSee('(আন্দাজ)');
        }
        $this->clean($this->get(route('panel.fat_weights.index', ['day' => '2026-12-22'])))->assertSee('ফিতায়, আন্দাজ');
        $this->get(route('panel.fat_cattle.print'))->assertOk()->assertSee('ফিতায় বা চোখে মাপা ওজন আন্দাজ।');
        $this->get(route('panel.fat_weights.blank'))->assertOk()->assertSee('এতে শুধু আন্দাজ ওজন পাওয়া যায়।');
        $this->get(route('panel.fat_cattle.export'))->assertOk();
    }
}
