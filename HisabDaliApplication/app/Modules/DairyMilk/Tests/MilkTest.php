<?php

namespace App\Modules\DairyMilk\Tests;

use App\Modules\DairyCows\Support\Cows;
use App\Modules\DairyCows\Support\DairySettings;
use App\Modules\DairyCows\Tests\DairySetup;
use App\Modules\DairyMilk\Models\DairyMilkDay;
use App\Modules\DairyMilk\Support\MilkFigures;
use App\Modules\DairyMilk\Support\Milkings;
use App\Modules\DairyMilk\Support\MilkNews;
use App\Modules\DairyMilk\Support\MilkSheet;
use App\Modules\Livestock\Models\LivestockRecord;
use App\Modules\Livestock\Models\LivestockUnit;
use App\Modules\Notifications\Models\Notification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** M58.02 Milk of the morning and evening: writing, correcting, two people at once, waiting days, where it went, the month, papers, the notice, rights. Added by hand (batch 35). */
class MilkTest extends TestCase
{
    use DairySetup;
    use RefreshDatabase;

    /** @param array<string, string> $milk @param array<string, string> $was @param array<string, mixed> $more @return array<string, mixed> */
    private function sheet(array $milk, array $was = [], array $more = []): array
    {
        return $more + ['day' => '2026-12-22', 'time' => 'morning', 'milk' => $milk, 'was' => $was + array_map(fn () => '', $milk)];
    }

    private function standing(LivestockUnit $cow, string $day = '2026-12-22'): array
    {
        return LivestockRecord::query()->standing()->where('livestock_unit_id', $cow->id)->where('kind', 'milk')->where('done_on', $day)->orderBy('created_at')->get()->map(fn ($r) => [$r->detail('at'), (float) $r->qty])->all();
    }

    public function test_the_page_is_written_with_bangla_digits_and_corrected_in_one_step(): void
    {
        $this->clean($this->get(route('panel.dairy_milk.index')))->assertSee(__('dairy_milk.none'));
        $a = $this->dairyCow('লালী');
        $b = $this->dairyCow('কালী');
        $dry = $this->dairyCow('ধলী', ['stage' => 'dry']);
        $this->clean($this->get(route('panel.dairy_milk.index')))->assertSee('লালী')->assertDontSee('ধলী')->assertSee(__('dairy_milk.last_none'));
        $this->post(route('panel.dairy_milk.save'), $this->sheet([$a->id => '৬.৫', $b->id => '৪'], [], ['day' => '২০২৬-১২-২২']))->assertSessionHasNoErrors()->assertRedirect(route('panel.dairy_milk.index', ['day' => '2026-12-22', 'time' => 'morning']))->assertSessionHas('success', fn ($s) => str_contains($s, '১০.৫'));
        $this->assertSame([[['morning', 6.5]], [['morning', 4.0]]], [$this->standing($a), $this->standing($b)]);
        // The same page sent again, as after the back button, writes nothing twice.
        $this->post(route('panel.dairy_milk.save'), $this->sheet([$a->id => '৬.৫', $b->id => '৪']))->assertSessionHasNoErrors()->assertRedirect();
        $this->assertSame(2, LivestockRecord::query()->where('kind', 'milk')->count());
        // Only the changed cow is touched.
        $this->post(route('panel.dairy_milk.save'), $this->sheet([$a->id => '7.25', $b->id => '4'], [$a->id => '6.5', $b->id => '4']))->assertSessionHasNoErrors()->assertRedirect();
        $this->assertSame([[['morning', 7.25]], 1, 2], [$this->standing($a), LivestockRecord::query()->where('livestock_unit_id', $b->id)->where('kind', 'milk')->count(), LivestockRecord::query()->where('livestock_unit_id', $a->id)->where('kind', 'milk')->count()]);
        $this->assertSame(__('dairy_milk.corrected'), LivestockRecord::query()->whereNotNull('cancelled_at')->sole()->cancel_reason);
        // The evening stands beside the morning; an emptied field takes the figure away; a nought is a figure.
        $this->post(route('panel.dairy_milk.save'), $this->sheet([$a->id => '3', $b->id => '0'], [], ['time' => 'evening']))->assertSessionHasNoErrors()->assertRedirect();
        $this->post(route('panel.dairy_milk.save'), $this->sheet([$b->id => ''], [$b->id => '4']))->assertSessionHasNoErrors()->assertRedirect();
        $this->assertSame([7.25, 3.0, null, 0.0], [$this->litre($a, '2026-12-22', 'morning'), $this->litre($a, '2026-12-22', 'evening'), $this->litre($b, '2026-12-22', 'morning'), $this->litre($b, '2026-12-22', 'evening')]);
        $this->clean($this->get(route('panel.dairy_milk.index', ['day' => '2026-12-22', 'time' => 'morning'])))->assertSee('১০.২৫ লিটার')->assertSee('১/২');
        $this->clean($this->get(route('panel.livestock.records.show', LivestockRecord::query()->standing()->where('kind', 'milk')->first())))->assertSee('সকালে');
        $this->post(route('panel.dairy_milk.save'), $this->sheet([$a->id => '৬১', $b->id => 'x'], [], ['time' => 'noon', 'day' => '2026-12-23']))->assertSessionHasErrors(['milk.'.$a->id, 'milk.'.$b->id, 'time', 'day']);
        $this->post(route('panel.dairy_milk.save'), ['day' => ['x'], 'time' => ['y'], 'milk' => 'z', 'went' => 'q'])->assertSessionHasErrors(['day', 'time', 'milk', 'went']);
        $this->assertSame(0, LivestockRecord::query()->where('livestock_unit_id', $dry->id)->where('kind', 'milk')->count());
    }

    public function test_two_people_at_the_same_cow(): void
    {
        $a = $this->dairyCow('লালী');
        $b = $this->dairyCow('কালী');
        $this->milk($a, '2026-12-22', 'morning', 5);
        // The second one had opened the page while it was empty.
        $page = $this->from(route('panel.dairy_milk.index', ['day' => '2026-12-22', 'time' => 'morning']));
        $page->post(route('panel.dairy_milk.save'), $this->sheet([$a->id => '6', $b->id => '4']))->assertRedirect()->assertSessionHasErrors('milk');
        $this->assertSame([5.0, null], [$this->litre($a, '2026-12-22', 'morning'), $this->litre($b, '2026-12-22', 'morning')]);
        // His own figures are still there and the new one stands as "was": the second press goes through.
        $html = (string) $this->get(route('panel.dairy_milk.index', ['day' => '2026-12-22', 'time' => 'morning']))->assertOk()->assertSee('লালী এর দুধ')->getContent();
        $this->assertStringContainsString('name="was['.$a->id.']" value="5"', $html);
        $this->assertMatchesRegularExpression('/name="milk\['.$a->id.'\]"[^>]*value="৬"/u', $html);
        $page->post(route('panel.dairy_milk.save'), $this->sheet([$a->id => '6', $b->id => '4'], [$a->id => '5']))->assertSessionHasNoErrors()->assertRedirect();
        $this->assertSame([6.0, 4.0], [$this->litre($a, '2026-12-22', 'morning'), $this->litre($b, '2026-12-22', 'morning')]);
        // Untouched fields of an old page change nothing.
        $page->post(route('panel.dairy_milk.save'), $this->sheet([$a->id => '', $b->id => '']))->assertSessionHasNoErrors()->assertRedirect();
        $this->assertSame(6.0, $this->litre($a, '2026-12-22', 'morning'));
    }

    public function test_a_row_with_both_times_of_the_older_form_is_not_counted_twice(): void
    {
        $a = $this->dairyCow();
        $this->record($a, 'milk', ['done_on' => '2026-12-21', 'morning' => '5', 'evening' => '3.5']);
        $this->assertSame([5.0, 3.5], [$this->litre($a, '2026-12-21', 'morning'), $this->litre($a, '2026-12-21', 'evening')]);
        $this->assertSame(1, $this->milk($a, '2026-12-21', 'morning', 6));
        $this->assertSame([6.0, 3.5], [$this->litre($a, '2026-12-21', 'morning'), $this->litre($a, '2026-12-21', 'evening')]);
        $this->assertSame(9.5, (float) LivestockRecord::query()->standing()->where('kind', 'milk')->sum('qty'));
        $this->assertSame(1, $this->milk($a, '2026-12-21', 'evening', null));
        $this->assertSame([6.0, null], [$this->litre($a, '2026-12-21', 'morning'), $this->litre($a, '2026-12-21', 'evening')]);
    }

    public function test_a_figure_with_three_digits_of_another_page_can_be_put_right(): void
    {
        $a = $this->dairyCow();
        $this->record($a, 'milk', ['done_on' => '2026-12-22', 'morning' => '5.125']);
        // The page shows two digits; it is the same figure all the same.
        $this->post(route('panel.dairy_milk.save'), $this->sheet([$a->id => '6'], [$a->id => '5.13']))->assertSessionHasNoErrors();
        $this->assertSame(6.0, $this->litre($a, '2026-12-22', 'morning'));
    }

    public function test_milk_that_may_not_be_sold_and_less_than_usual(): void
    {
        $a = $this->dairyCow('লালী');
        $b = $this->dairyCow('কালী');
        foreach ([18, 19, 20, 21] as $d) {
            $this->milk($a, '2026-12-'.$d, 'morning', 8);
        }
        $this->milk($a, '2026-12-22', 'morning', 5);
        $this->milk($b, '2026-12-22', 'morning', 4);
        $this->record($b, 'treatment', ['done_on' => '2026-12-21', 'name' => 'মক্সিলিন', 'wait' => ['milk' => 3]]);
        $sheet = MilkSheet::of($this->business, '2026-12-22', 'morning');
        $this->assertSame([true, false, 8.0, 4.0, 9.0], [$sheet['rows'][$a->id]['less'], $sheet['rows'][$b->id]['less'], $sheet['rows'][$a->id]['last'], $sheet['sum']['blocked'], $sheet['sum']['total']]);
        $this->clean($this->get(route('panel.dairy_milk.index', ['time' => 'morning'])))->assertSee('আজ কম, দেখে নিন')->assertSee('২৪-১২-২০২৬ পর্যন্ত (মক্সিলিন)')->assertSee(__('dairy_milk.blocked'))->assertSee('আগের সকাল ৮');
        // 30 percent below may be asked for by the farm; 5 of 8 is 37.5.
        DairySettings::save($this->business, ['drop_pct' => 40]);
        $this->assertFalse(MilkSheet::of($this->business->refresh(), '2026-12-22', 'morning')['rows'][$a->id]['less']);
        $this->assertNull(MilkFigures::own(['2026-12-20' => ['morning' => 5.0, 'evening' => null]], '2026-12-22', 'morning'));
    }

    public function test_where_the_milk_went_adds_up(): void
    {
        $a = $this->dairyCow('লালী');
        $this->post(route('panel.dairy_milk.save'), $this->sheet([$a->id => '10'], [], ['went' => ['calf' => '১.৫', 'home' => '১', 'spoiled' => ''], 'went_was' => ['calf' => '0', 'home' => '0', 'spoiled' => '0'], 'note' => 'মেহমান এসেছিল', 'note_was' => '']))->assertSessionHasNoErrors()->assertRedirect();
        $this->trade('sale', $a, ['qty' => '6', 'amount_paisa' => 42000], ['what' => 'milk', 'done_on' => '2026-12-22']);
        $day = MilkSheet::of($this->business, '2026-12-22', 'morning');
        $this->assertSame([10.0, 6.0, 1.5, 1.0, 1.5], [$day['sum']['total'], $day['went']['sold'], $day['went']['calf'], $day['went']['home'], $day['left']]);
        $this->clean($this->get(route('panel.dairy_milk.index', ['time' => 'evening'])))->assertSee('মেহমান এসেছিল')->assertSee('১.৫ লিটার');
        // Somebody else changed the field in between.
        $this->post(route('panel.dairy_milk.save'), $this->sheet([], [], ['went' => ['calf' => '3'], 'went_was' => ['calf' => '0']]))->assertSessionHasErrors('calf');
        $this->post(route('panel.dairy_milk.save'), $this->sheet([], [], ['went' => ['calf' => '6'], 'went_was' => ['calf' => '1.5']]))->assertSessionHasNoErrors()->assertRedirect();
        $this->assertSame([6.0, 'মেহমান এসেছিল'], [DairyMilkDay::query()->sole()->calf, DairyMilkDay::query()->sole()->note]);
        $this->clean($this->get(route('panel.dairy_milk.index')))->assertSee('৩ লিটার বেশি লেখা আছে');
        // A sale that is taken back is not sold milk.
        \App\Modules\LivestockBooks\Support\Trades::undo(\App\Modules\LivestockBooks\Models\LivestockTrade::query()->sole(), 'ভুল লেখা হয়েছিল', (string) $this->user->id);
        $this->assertSame(3.0, MilkSheet::of($this->business, '2026-12-22', 'morning')['left']);
    }

    public function test_the_month_the_papers_and_the_line_of_a_cow(): void
    {
        $a = $this->dairyCow('লালী');
        $b = $this->dairyCow('কালী');
        foreach (['2026-12-01' => 5, '2026-12-02' => 7, '2026-12-04' => 6] as $day => $l) {
            $this->milk($a, $day, 'morning', $l);
            $this->milk($a, $day, 'evening', 2);
        }
        $this->milk($b, '2026-12-02', 'morning', 3);
        $this->milk($b, '2026-11-30', 'morning', 9);
        $month = MilkSheet::month($this->business, '2026-12');
        $this->assertSame([27.0, 24.0, 8.0, 3, 12.0, 0], [$month['litre'], $month['rows'][$a->id]['litre'], $month['rows'][$a->id]['average'], $month['rows'][$a->id]['days'], $month['days']['2026-12-02']['litre'], $month['days']['2026-12-03']['cows']]);
        $this->clean($this->get(route('panel.dairy_milk.month')))->assertSee('লালী')->assertSee('২৭ লিটার');
        $this->clean($this->get(route('panel.dairy_milk.month', ['month' => '২০২৬-১০'])))->assertSee(__('dairy_milk.month.none'));
        $this->get(route('panel.dairy_milk.month', ['month' => '2027-13']))->assertOk();
        $this->clean($this->get(route('panel.dairy_milk.print')))->assertSee('ডিসেম্বর ২০২৬');
        $this->clean($this->get(route('panel.dairy_milk.blank')))->assertSee('লালী')->assertSee('২৮-১২-২০২৬');
        $this->get(route('panel.dairy_milk.export'))->assertOk()->assertHeader('content-type', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
        $line = MilkFigures::curve($this->business, (string) $a->id);
        $this->assertSame([4, null, 8.0], [count($line), $line[2]['litre'], $line[3]['litre']]);
        $this->assertSame(['2026-12', '2026-11'], array_keys(MilkFigures::months((string) $b->id)));
        $this->clean($this->get(route('panel.dairy_cows.show', $a)))->assertSee('<polyline', false);
    }

    public function test_days_that_may_be_written(): void
    {
        $a = $this->dairyCow('লালী', ['got_on' => '2026-01-01', 'in_milk_since' => '2026-12-10']);
        $this->assertSame('day_later', $this->dairyRefusal(fn () => Milkings::checkDay('2026-12-23')));
        $this->post(route('panel.dairy_milk.save'), $this->sheet([$a->id => '5'], [], ['day' => '2026-10-01']))->assertSessionHasErrors('day');
        $this->clean($this->get(route('panel.dairy_milk.index', ['day' => '2026-10-01'])))->assertSee(__('dairy_milk.old'))->assertDontSee('name="milk[', false);
        // Before she calved she is not on the sheet, after it she is.
        $this->assertCount(0, MilkSheet::of($this->business, '2026-12-09', 'morning')['rows']);
        $this->assertCount(1, MilkSheet::of($this->business, '2026-12-10', 'morning')['rows']);
        // Dry today, but the day on which she gave milk still shows her.
        $this->milk($a, '2026-12-12', 'morning', 5);
        Cows::dry($a, '2026-12-20', null);
        $this->assertCount(1, MilkSheet::of($this->business, '2026-12-12', 'morning')['rows']);
        // She is gone: seen, not written.
        $this->record($a, 'death', ['done_on' => '2026-12-21', 'heads' => 1]);
        $this->clean($this->get(route('panel.dairy_milk.index', ['day' => '2026-12-12', 'time' => 'morning'])))->assertSee(__('dairy_milk.gone'))->assertDontSee('name="milk[', false);
        $this->get(route('panel.dairy_milk.index', ['day' => '2026-02-31', 'time' => ['x']]))->assertOk();
    }

    public function test_the_notice_of_the_evening_comes_once(): void
    {
        $a = $this->dairyCow();
        $this->clockAt('2026-12-22 21:00');
        // A farm that never wrote milk is left alone.
        $this->assertSame(0, MilkNews::run());
        $this->milk($a, '2026-12-20', 'morning', 5);
        $this->milk($a, '2026-12-22', 'morning', 5);
        $this->assertSame(['evening'], MilkNews::missing($this->business, '2026-12-22'));
        $this->assertSame([1, 0], [MilkNews::run(), MilkNews::run()]);
        $n = Notification::query()->withoutGlobalScopes()->where('type', 'dairy.milk')->where('channel', Notification::IN_APP)->sole();
        $this->assertStringContainsString('time=evening', (string) $n->url);
        $this->assertStringNotContainsString('dairy_milk.', $n->title.$n->body);
        $this->clockAt('2026-12-23 21:00');
        $this->milk($a, '2026-12-23', 'morning', 5);
        $this->milk($a, '2026-12-23', 'evening', 0);
        $this->assertSame(0, MilkNews::run());
        $this->clockAt('2026-12-24 21:00');
        DairySettings::save($this->business, ['notice' => 0]);
        $this->assertSame(0, MilkNews::run());
        DairySettings::save($this->business, ['notice' => 1]);
        $this->assertSame(['morning', 'evening'], MilkNews::missing($this->business, '2026-12-24'));
        $this->assertSame(1, MilkNews::run());
    }

    public function test_rights_and_another_farm(): void
    {
        $a = $this->dairyCow();
        $this->only(['agri.livestock.unit.view']);
        $this->clean($this->get(route('panel.dairy_milk.index')))->assertDontSee('name="milk[', false)->assertDontSee(__('dairy_milk.went.sell'));
        $this->post(route('panel.dairy_milk.save'), $this->sheet([$a->id => '5']))->assertForbidden();
        $this->only(['agri.livestock.unit.view', 'agri.livestock.record.create']);
        $this->post(route('panel.dairy_milk.save'), $this->sheet([$a->id => '5']))->assertSessionHasNoErrors()->assertRedirect();
        $this->clean($this->get(route('panel.dairy_milk.index')))->assertDontSee('৳');

        [, $other] = $this->owner('dairy');
        $this->livestockOn($other);
        $this->post(route('panel.dairy_milk.save'), $this->sheet([$a->id => '9'], [$a->id => '5']))->assertRedirect();
        $this->assertSame(5.0, $this->litre($a, '2026-12-22', 'morning'));
        $this->get(route('panel.dairy_milk.index'))->assertOk()->assertDontSee('লালী');
    }

    public function test_a_big_herd_needs_few_queries(): void
    {
        for ($i = 1; $i <= 8; $i++) {
            $this->milk($this->dairyCow('গাভী '.$i), '2026-12-21', 'morning', 5);
        }

        $count = function (string $url): int {
            DB::enableQueryLog();
            DB::flushQueryLog();
            $this->get($url)->assertOk();

            return count(DB::getQueryLog());
        };
        $eight = [$count(route('panel.dairy_milk.index')), $count(route('panel.dairy_cows.index')), $count(route('panel.dairy_milk.month'))];

        for ($i = 9; $i <= 16; $i++) {
            $this->milk($this->dairyCow('গাভী '.$i), '2026-12-21', 'morning', 5);
        }

        foreach ([route('panel.dairy_milk.index'), route('panel.dairy_cows.index'), route('panel.dairy_milk.month')] as $k => $url) {
            $this->assertLessThanOrEqual($eight[$k] + 1, $count($url), $url);
        }
    }

    public function test_every_page_in_english(): void
    {
        $a = $this->dairyCow('Lali');
        $this->milk($a, '2026-12-22', 'morning', 5);
        $this->record($a, 'treatment', ['name' => 'Moxilin', 'done_on' => '2026-12-21', 'wait' => ['milk' => 3]]);
        $this->language('en');

        foreach (['index' => ['time' => 'morning'], 'month' => [], 'print' => [], 'blank' => []] as $page => $with) {
            $this->english(route('panel.dairy_milk.'.$page, $with));
        }
    }
}
