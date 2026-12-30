<?php

namespace App\Modules\PoultryDaily\Tests;

use App\Models\Unit;
use App\Modules\Livestock\Models\LivestockBatch;
use App\Modules\Livestock\Models\LivestockRecord;
use App\Modules\Livestock\Support\Heads;
use App\Modules\PoultryDaily\Models\PoultryFarm;
use App\Modules\PoultryDaily\Support\DaySheet;
use App\Modules\PoultryDaily\Support\FarmChoices;
use App\Modules\PoultryDaily\Support\FlockDays;
use App\Modules\PoultryFlocks\Tests\PoultrySetup;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/** M57.02 The evening sheet of a poultry farm. Added by hand (batch 35). */
class DaySheetTest extends TestCase
{
    use PoultrySetup;
    use RefreshDatabase;

    /** @param array<string, array<string, mixed>> $rows */
    private function sheet(array $rows, string $day = '2026-12-22'): TestResponse
    {
        return $this->post(route('panel.poultry_daily.store'), ['day' => $day, 'rows' => $rows, 'stock_location_id' => $this->store()]);
    }

    private function standing(LivestockBatch $batch, string $kind): ?LivestockRecord
    {
        return LivestockRecord::query()->standing()->where('livestock_batch_id', $batch->id)->where('kind', $kind)->where('done_on', '2026-12-22')->first();
    }

    public function test_one_evening_with_bangla_digits_and_sent_twice(): void
    {
        $a = $this->flock();
        $b = $this->flock(['use' => 'sonali']);
        $this->get(route('panel.poultry_daily.index'))->assertOk()->assertSee(__('poultry_daily.fields.water'))->assertSee('বয়স ২২ দিন');
        $rows = [$a->id => ['feed' => '১১২.৫', 'unit' => 'kg', 'from' => '', 'water' => '২৪০', 'dead' => '৩', 'cause' => 'গরমে', 'lost' => '১', 'weight' => '১.১৫', 'sample' => '২০', 'note' => 'ভালো আছে'], $b->id => ['feed' => '২', 'unit' => 'bag', 'water' => '', 'dead' => '', 'weight' => '']];
        $this->sheet($rows)->assertSessionHasNoErrors()->assertSessionHas('success', __('poultry_daily.saved'));
        $this->sheet($rows)->assertSessionHasNoErrors()->assertSessionHas('success', __('poultry_daily.nothing_new'));
        $this->assertSame([1011, 1015], [Heads::of($a)->alive, Heads::of($b)->alive]);
        // Two bags are 100 kg; six records for the first flock and one for the second.
        $this->assertSame([112.5, 100.0, 240.0, 7], [$this->standing($a, 'feed')->qty, $this->standing($b, 'feed')->qty, $this->standing($a, 'drink')->qty, LivestockRecord::query()->whereIn('kind', array_values(DaySheet::FIELDS))->where('done_on', '2026-12-22')->count()]);
        $line = FlockDays::of($a)['2026-12-22'];
        $this->assertSame([22, 1015, 1011, 3, 1, 8, 1.15, 'ভালো আছে'], [$line['age'], $line['there'], $line['alive'], $line['dead'], $line['lost'], $line['dead_sum'], $line['weight'], $line['note']]);
        $this->assertEqualsWithDelta(110.84, $line['per_bird'], 0.01);
        $this->get(route('panel.poultry_daily.index'))->assertOk()->assertSee('value="১১২.৫"', false)->assertSee('value="গরমে"', false);
        $this->get(route('panel.poultry_flocks.index'))->assertOk()->assertSee(__('poultry_flocks.now.today_done'));
    }

    public function test_only_what_changed_is_put_right(): void
    {
        $batch = $this->flock();
        $id = (string) $batch->id;
        $item = $this->feed('ব্রয়লার ফিড', '500');
        $row = ['feed' => '100', 'unit' => 'kg', 'from' => (string) $item->id, 'water' => '200', 'dead' => '2', 'cause' => 'জানা নেই'];
        $this->sheet([$id => $row])->assertSessionHasNoErrors();
        $feed = $this->standing($batch, 'feed');
        $this->assertSame([400.0, 500000, 'livestock_use'], [$this->stock($item), $this->balance('5981', operation: (string) $batch->operation_id), $feed->voucher->voucher_type]);
        $was = fn () => ['feed' => (string) $this->standing($batch, 'feed')?->id, 'water' => (string) $this->standing($batch, 'drink')?->id, 'dead' => (string) $this->standing($batch, 'death')?->id];
        $before = $was();

        // 90 kg it was: stock and money follow, water and the dead stay as they are.
        $this->sheet([$id => ['feed' => '৯০', 'was' => $before] + $row])->assertSessionHasNoErrors();
        $this->assertSame([410.0, 450000], [$this->stock($item), $this->balance('5981', operation: (string) $batch->operation_id)]);
        $after = $was();
        $this->assertNotSame($before['feed'], $after['feed']);
        $this->assertSame([$before['water'], $before['dead']], [$after['water'], $after['dead']]);
        $this->assertSame(__('poultry_daily.fixed_reason'), $feed->refresh()->cancel_reason);
        // The same correction sent again changes nothing.
        $this->sheet([$id => ['feed' => '৯০', 'was' => $before] + $row])->assertSessionHasNoErrors()->assertSessionHas('success', __('poultry_daily.nothing_new'));
        $this->assertSame(410.0, $this->stock($item));

        // Three bags of the item's own size, then nothing at all and one dead fewer.
        $item->forceFill(['pack_unit_id' => Unit::query()->where('key', 'bag')->value('id'), 'pack_factor' => 25])->save();
        $this->sheet([$id => ['feed' => '3', 'unit' => 'bag', 'was' => $after] + $row])->assertSessionHasNoErrors();
        $this->assertSame(425.0, $this->stock($item));
        $this->sheet([$id => ['feed' => '', 'dead' => '1', 'was' => $was()] + $row])->assertSessionHasNoErrors();
        $this->assertSame([500.0, 0, null, 1014], [$this->stock($item), $this->balance('5981'), $this->standing($batch, 'feed'), Heads::of($batch)->alive]);
        // More than there is in the store: nothing of the sheet is written.
        $this->sheet([$id => ['feed' => '5000', 'water' => '999', 'was' => $was()] + $row]);
        $this->assertSame([500.0, 200.0, null], [$this->stock($item), $this->standing($batch, 'drink')->qty, $this->standing($batch, 'feed')]);
    }

    public function test_feed_bought_on_the_spot(): void
    {
        $batch = $this->flock();
        $id = (string) $batch->id;
        $row = ['feed' => '2', 'unit' => 'bag', 'from' => 'bought', 'cost' => '৬,৮০০', 'pay' => 'now', 'payment_account_id' => $this->account('1010')];
        $this->sheet([$id => ['cost' => ''] + $row])->assertSessionHasErrors('rows.'.$id);
        $this->sheet([$id => $row])->assertSessionHasNoErrors();
        $this->assertSame([680000, 100.0], [$this->balance('5981'), $this->standing($batch, 'feed')->qty]);
        $this->get(route('panel.poultry_daily.index'))->assertOk()->assertSee('৬৮০০');
        $dealer = $this->party();
        $this->sheet([$id => ['cost' => '7000', 'pay' => 'due', 'party_id' => (string) $dealer->id, 'was' => ['feed' => (string) $this->standing($batch, 'feed')->id]] + $row])->assertSessionHasNoErrors();
        $this->assertSame([700000, -700000, -4000000], [$this->balance('5981'), $this->balance('2010'), $this->balance('1010')]);
        // A helper sees that feed is written, not for how much, and cannot buy.
        $this->signInStaff($this->business, 'data_entry');
        $this->get(route('panel.poultry_daily.index'))->assertOk()->assertDontSee('৭০০০')->assertDontSee('৭,০০০')->assertSee('১০০ কেজি')->assertDontSee(__('poultry_daily.from.bought'));
        $this->sheet([$id => $row])->assertSessionHasErrors('rows.'.$id.'.from');
    }

    public function test_two_people_at_once_and_somebody_elses_line(): void
    {
        $batch = $this->flock();
        $id = (string) $batch->id;
        $this->sheet([$id => ['water' => '200']])->assertSessionHasNoErrors();
        // Another page, opened before that: the same number is fine, an empty field is no order, another number is refused.
        $this->sheet([$id => ['water' => '200']])->assertSessionHasNoErrors();
        $this->sheet([$id => ['water' => '']])->assertSessionHasNoErrors();
        $this->sheet([$id => ['water' => '150', 'dead' => '4']])->assertSessionHasErrors('rows.'.$id);
        $this->assertSame([200.0, null], [$this->standing($batch, 'drink')->qty, $this->standing($batch, 'death')]);

        // A helper puts right what he wrote himself, nothing of others.
        $helper = $this->signInStaff($this->business, 'data_entry');
        $this->get(route('panel.poultry_daily.index'))->assertOk()->assertSee(__('poultry_daily.locked', ['what' => '২০০ লিটার']));
        $this->sheet([$id => ['water' => '150', 'was' => ['water' => (string) $this->standing($batch, 'drink')->id]]])->assertSessionHasErrors('rows.'.$id);
        $this->sheet([$id => ['dead' => '2']])->assertSessionHasNoErrors();
        $this->sheet([$id => ['dead' => '3', 'was' => ['dead' => (string) $this->standing($batch, 'death')->id]]])->assertSessionHasNoErrors();
        $this->assertSame(1012, Heads::of($batch)->alive);
    }

    public function test_days_heads_and_other_farms(): void
    {
        $batch = $this->flock();
        $id = (string) $batch->id;
        $this->sheet([$id => ['water' => '100']], '2026-12-15')->assertSessionHasNoErrors()->assertRedirect(route('panel.poultry_daily.index', ['day' => '2026-12-15']));
        $this->sheet([$id => ['water' => '100']], '2026-12-14')->assertSessionHasErrors('day');
        $this->sheet([$id => ['water' => '100']], '2026-12-23')->assertSessionHasErrors('day');
        $this->sheet([$id => ['dead' => '5000']])->assertSessionHasErrors('rows.'.$id);
        $this->sheet([$id => ['weight' => '', 'sample' => '10']])->assertSessionHasErrors('rows.'.$id);
        $this->sheet([$id => ['water' => ['1']]])->assertSessionHasErrors('rows.'.$id.'.water');
        $this->sheet([(string) Str::uuid() => ['water' => '100']])->assertSessionHasErrors('rows');
        $this->get(route('panel.poultry_daily.index', ['day' => 'কাল']))->assertOk();
        $this->get(route('panel.poultry_daily.index', ['day' => ['x']]))->assertOk();

        // Two kinds of feed on one day: shown, and not touched by the sheet.
        $this->record($batch, 'feed', ['qty' => 40, 'unit' => 'kg', 'source' => 'none', 'name' => 'স্টার্টার', 'done_on' => '2026-12-22']);
        $this->record($batch, 'feed', ['qty' => 20, 'unit' => 'kg', 'source' => 'none', 'name' => 'গ্রোয়ার', 'done_on' => '2026-12-22']);
        $this->get(route('panel.poultry_daily.index'))->assertOk()->assertSee(__('poultry_daily.several', ['what' => '৬০ কেজি']));
        $this->sheet([$id => ['feed' => '10']])->assertSessionHasNoErrors();
        $this->assertSame(60.0, FlockDays::of($batch)['2026-12-22']['feed']);

        [, $other] = $this->owner('poultry');
        $this->livestockOn($other);
        $this->sheet([$id => ['water' => '5']])->assertSessionHasErrors('rows');
        $this->get(route('panel.poultry_daily.show', $batch))->assertNotFound();
        $this->get(route('panel.poultry_daily.blank', $batch))->assertNotFound();
        $this->signInStaff($other, 'viewer');
        $this->get(route('panel.poultry_daily.index'))->assertOk();
        $this->sheet([$id => ['water' => '5']])->assertForbidden();
    }

    public function test_a_day_that_is_much_lower_than_the_one_before(): void
    {
        $batch = $this->flock();
        $this->record($batch, 'feed', ['qty' => 100, 'unit' => 'kg', 'source' => 'none', 'done_on' => '2026-12-21']);
        $this->record($batch, 'drink', ['qty' => 200, 'done_on' => '2026-12-21']);
        $this->sheet([(string) $batch->id => ['feed' => '80', 'water' => '140']])->assertSessionHasNoErrors();
        $this->get(route('panel.poultry_daily.index'))->assertOk()->assertSee(__('poultry_daily.drop.water', ['was' => '২০০', 'now' => '১৪০']))->assertDontSee(__('poultry_daily.drop.feed', ['was' => '১০০', 'now' => '৮০']));
        // Half of them sold: half of the feed is no news.
        $this->trade('sale', $batch, ['heads' => 500, 'qty' => '900', 'amount_paisa' => 13500000], ['done_on' => '2026-12-22']);
        $days = FlockDays::of($batch);
        $this->assertSame([1015, 515], [$days['2026-12-22']['there'], $days['2026-12-22']['alive']]);
        $this->assertCount(1, FlockDays::drops($days['2026-12-22'], $days['2026-12-21']));
        $half = ['there' => 500, 'feed' => 50.0, 'water' => 100.0];
        $this->assertSame([], FlockDays::drops($half, ['there' => 1000, 'feed' => 100.0, 'water' => 200.0]));
    }

    public function test_the_bag_and_the_notice_are_the_farms_choice(): void
    {
        $batch = $this->flock();
        $this->assertSame(['bag_kg' => 50.0, 'notice' => true], FarmChoices::of($this->business));
        $this->post(route('panel.poultry_daily.choices'), ['bag_kg' => '০'])->assertSessionHasErrors('bag_kg');
        $this->post(route('panel.poultry_daily.choices'), ['bag_kg' => '২৫'])->assertSessionHasNoErrors();
        $this->assertSame([['bag_kg' => 25.0, 'notice' => false], 1], [FarmChoices::of($this->business), PoultryFarm::query()->count()]);
        $this->sheet([(string) $batch->id => ['feed' => '৪', 'unit' => 'bag']])->assertSessionHasNoErrors();
        $this->assertSame(100.0, $this->standing($batch, 'feed')->qty);
        $this->signInStaff($this->business, 'data_entry');
        $this->post(route('panel.poultry_daily.choices'), ['bag_kg' => '10'])->assertForbidden();
    }

    public function test_the_sheet_asks_little_of_the_database(): void
    {
        $count = function (): int {
            DB::enableQueryLog();
            DB::flushQueryLog();
            $this->get(route('panel.poultry_daily.index'))->assertOk();

            return count(DB::getQueryLog());
        };
        $this->flock();
        $few = $count();
        $this->flock();
        $this->flock();
        $this->assertLessThanOrEqual($few + 1, $count());
    }

    public function test_feed_that_is_owed_stays_owed_when_the_kilos_are_put_right(): void
    {
        $batch = $this->flock();
        $id = (string) $batch->id;
        $dealer = $this->party();
        $feed = $this->record($batch, 'feed', ['done_on' => '2026-12-22', 'name' => 'গ্রোয়ার', 'qty' => '100', 'unit' => 'kg', 'source' => 'bought', 'cost_paisa' => 600000, 'pay' => 'due', 'party_id' => (string) $dealer->id]);
        $cash = $this->balance('1010');
        // The page says how it was paid for, so that saving it does not pay it in cash.
        $html = (string) $this->get(route('panel.poultry_daily.index'))->assertOk()->getContent();
        $this->assertMatchesRegularExpression('/name="rows\['.$id.'\]\[pay\]".*?<option value="due"[^>]*selected/s', $html);
        $this->assertMatchesRegularExpression('/<option value="'.$dealer->id.'"[^>]*selected/', $html);
        $row = ['feed' => '৯০', 'unit' => 'kg', 'from' => 'bought', 'cost' => '৬০০০', 'was' => ['feed' => (string) $feed->id]];
        $this->sheet([$id => $row + ['pay' => 'due', 'payment_account_id' => $this->account('1010'), 'party_id' => (string) $dealer->id]])->assertSessionHasNoErrors();
        $this->assertSame([90.0, 'গ্রোয়ার', -600000, $cash], [$this->standing($batch, 'feed')->qty, $this->standing($batch, 'feed')->detail('name'), $this->balance('2010'), $this->balance('1010')]);
        // A page that does not say how leaves it as it was.
        $this->sheet([$id => ['feed' => '95', 'was' => ['feed' => (string) $this->standing($batch, 'feed')->id]] + $row])->assertSessionHasNoErrors();
        $this->assertSame([95.0, -600000, $cash], [$this->standing($batch, 'feed')->qty, $this->balance('2010'), $this->balance('1010')]);
        // And he can say that it was paid after all.
        $this->sheet([$id => ['feed' => '95', 'pay' => 'now', 'payment_account_id' => $this->account('1010'), 'was' => ['feed' => (string) $this->standing($batch, 'feed')->id]] + $row])->assertSessionHasNoErrors();
        $this->assertSame([0, $cash - 600000, 600000], [$this->balance('2010'), $this->balance('1010'), $this->balance('5981')]);
    }

    public function test_feed_kept_by_the_maund_goes_out_by_its_weight(): void
    {
        $batch = $this->flock();
        $item = $this->feed('ভুট্টা', '10', '2000');
        $item->forceFill(['base_unit_id' => Unit::query()->where('key', 'maund')->value('id')])->save();
        $row = ['feed' => '40', 'unit' => 'kg', 'from' => (string) $item->id];
        $this->sheet([(string) $batch->id => $row])->assertSessionHasNoErrors();
        $this->assertSame([9.0, 200000], [$this->stock($item), $this->balance('5981')]);
        // Shown in kilos again, so the same page saved once more changes nothing.
        $this->assertSame(40.0, DaySheet::shown($this->standing($batch, 'feed')));
        $this->assertSame(40.0, FlockDays::of($batch)['2026-12-22']['feed']);
        $this->sheet([(string) $batch->id => $row])->assertSessionHasNoErrors();
        $this->sheet([(string) $batch->id => ['feed' => '2', 'unit' => 'bag', 'was' => ['feed' => (string) $this->standing($batch, 'feed')->id]] + $row])->assertSessionHasNoErrors();
        $this->assertSame(7.5, $this->stock($item));
    }

    public function test_the_farm_is_held_before_the_shed_as_every_voucher_does(): void
    {
        $batch = $this->flock();
        $held = [];
        DB::listen(function ($query) use (&$held) {
            preg_match('/ for (no key )?update/', $query->sql) === 1 && preg_match('/from "(\w+)"/', $query->sql, $m) === 1 && $held[] = $m[1];
        });
        $this->sheet([(string) $batch->id => ['water' => '50', 'dead' => '1']])->assertSessionHasNoErrors();
        $this->assertSame(['businesses', 'livestock_units'], array_slice($held, 0, 2));
    }
}
