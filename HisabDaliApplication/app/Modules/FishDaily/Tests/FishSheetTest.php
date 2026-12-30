<?php

namespace App\Modules\FishDaily\Tests;

use App\Models\Voucher;
use App\Modules\FishDaily\Support\FarmChoices;
use App\Modules\FishDaily\Support\Feed;
use App\Modules\FishDaily\Support\FishBook;
use App\Modules\Livestock\Models\LivestockRecord;
use App\Modules\Livestock\Support\Heads;
use App\Modules\Livestock\Support\Records;
use App\Modules\Vouchers\Support\Vouchers;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

/** M85.03 The evening sheet, and the same feed for several ponds. Added by hand (batch 47). */
class FishSheetTest extends TestCase
{
    use FishDailySetup;
    use RefreshDatabase;

    public function test_the_day_of_two_ponds_in_one_save(): void
    {
        $big = $this->fish();
        $small = $this->fish('ছোট পুকুর', 10);
        $kind = $big->kinds()->first();
        $rows = [(string) $big->id => ['feed' => '১২.৫', 'unit' => 'kg', 'name' => 'ভাসমান খাবার', 'morning' => '৫', 'dead' => '৩', 'kind_id' => (string) $kind->id, 'cause' => 'গরমে', 'look' => 'green', 'note' => 'সব ঠিক'], (string) $small->id => ['feed' => '', 'dead' => '', 'look' => '', 'note' => '']];
        $this->sheet($rows)->assertRedirect(route('panel.fish_daily.index'))->assertSessionHasNoErrors()->assertSessionHas('success', __('fish_daily.saved'));

        $feed = $this->there('feed')->sole();
        $this->assertSame([12.5, 'kg', 5.0, 12.5, null], [$feed->qty, $feed->unit, (float) $feed->detail('morning'), (float) $feed->detail('kg'), $feed->voucher_id]);
        $this->assertSame([-3, (string) $kind->id, 'গরমে'], [$this->there('death')->sole()->heads, (string) $this->there('death')->sole()->livestock_batch_kind_id, $this->there('death')->sole()->detail('cause')]);
        $this->assertSame(['green', 'সব ঠিক'], [$this->there('note')->sole()->detail('look'), $this->there('note')->sole()->detail('note')]);
        $this->assertSame(397, Heads::of($big)->alive);
        $this->assertCount(0, LivestockRecord::query()->standing()->where('livestock_batch_id', $small->id)->whereIn('kind', ['feed', 'death', 'note'])->get());
        $this->assertSame([(string) $big->id => 12.5], FishBook::kilos($this->business, [(string) $big->id, (string) $small->id]));

        // The page shows it; the same again is one day.
        $was = ['feed' => (string) $feed->id, 'dead' => (string) $this->there('death')->sole()->id, 'note' => (string) $this->there('note')->sole()->id];
        $this->get(route('panel.fish_daily.index'))->assertOk()->assertSee('বড় পুকুর')->assertSee('ছোট পুকুর')->assertSee('১২.৫')->assertSee('ভাসমান খাবার')->assertSee($was['feed']);
        $rows[(string) $big->id]['was'] = $was;
        $this->sheet($rows)->assertSessionHas('success', __('fish_daily.nothing_new'));
        $this->assertSame(1, LivestockRecord::query()->where('kind', 'feed')->count());

        // Put right in one step; a field he empties goes.
        $rows[(string) $big->id] = ['feed' => '15', 'morning' => '5', 'dead' => '', 'note' => 'সব ঠিক', 'look' => 'green'] + $rows[(string) $big->id];
        $this->sheet($rows)->assertSessionHasNoErrors();
        $this->assertSame(15.0, $this->there('feed')->sole()->qty);
        $this->assertCount(0, $this->there('death'));
        $this->assertSame(400, Heads::of($big)->alive);

        // The old page of somebody else overwrites nothing.
        $rows[(string) $big->id]['feed'] = '20';
        $this->sheet($rows)->assertSessionHasErrors('rows.'.$big->id);
        $this->assertSame(15.0, $this->there('feed')->sole()->qty);
    }

    public function test_bags_need_their_kilos_once(): void
    {
        $batch = $this->fish();
        $row = [(string) $batch->id => ['feed' => '2', 'unit' => 'bag', 'name' => 'ডুবন্ত']];
        $this->sheet($row)->assertSessionHasErrors('bag_kg');
        $this->assertCount(0, $this->there('feed'));
        $this->sheet($row, ['bag_kg' => '২৫'])->assertSessionHasNoErrors();
        $this->assertSame([50.0, 'kg'], [$this->there('feed')->sole()->qty, $this->there('feed')->sole()->unit]);
        $this->assertSame(25.0, FarmChoices::of($this->business)['bag_kg']);

        // Bags written on the common page count by them too.
        $this->record($batch, 'feed', ['qty' => '2', 'unit' => 'bag']);
        $this->assertSame([(string) $batch->id => 100.0], FishBook::kilos($this->business, [(string) $batch->id]));
        $this->sheet([(string) $batch->id => ['feed' => '5', 'morning' => '6']])->assertSessionHasErrors('rows.'.$batch->id);
        $this->sheet($row, ['day' => '2026-12-01'])->assertSessionHasErrors('day');
        $this->sheet([(string) Str::uuid() => ['feed' => '5']])->assertSessionHasErrors('rows');
    }

    public function test_feed_out_of_the_stock_and_bought(): void
    {
        $batch = $this->fish();
        $item = $this->feed('মাছের খাবার');
        $id = (string) $batch->id;
        $op = (string) $batch->operation_id;
        $this->sheet([$id => ['feed' => '10', 'from' => (string) $item->id]])->assertSessionHasNoErrors();
        $this->assertSame([90.0, 50000], [$this->stock($item), $this->balance('5981', operation: $op)]);
        $this->assertSame('মাছের খাবার', $this->there('feed')->sole()->detail('name'));
        // The next day the same feed stands ready, and nothing is written until he says how much.
        $this->clockAt('2026-12-23 19:00');
        $this->assertMatchesRegularExpression('/value="'.$item->id.'"\s+selected/', (string) $this->get(route('panel.fish_daily.index'))->assertOk()->assertSee('আগের বার')->getContent());
        $this->sheet([$id => ['feed' => '', 'from' => (string) $item->id, 'name' => 'মাছের খাবার']], ['day' => '2026-12-23'])->assertSessionHas('success', __('fish_daily.nothing_new'));
        $this->clockAt('2026-12-22 12:00');

        // Out of the stock was wrong: he bought it on the way and owes it.
        $shop = $this->party();
        $was = ['feed' => (string) $this->there('feed')->sole()->id];
        $this->sheet([$id => ['feed' => '10', 'from' => 'bought', 'cost' => '', 'was' => $was]])->assertSessionHasErrors('rows.'.$id);
        $this->sheet([$id => ['feed' => '10', 'from' => 'bought', 'cost' => '৬০০', 'pay' => 'due', 'party_id' => (string) $shop->id, 'was' => $was]])->assertSessionHasNoErrors();
        $this->assertSame([100.0, 60000, -60000], [$this->stock($item), $this->balance('5981', operation: $op), $this->balance('2010')]);
        $this->get(route('panel.fish_daily.index'))->assertOk()->assertSee('৬০০');
        $this->assertSame(0, $this->balance('1010'));
        // The paper goes only with the record.
        $this->assertNotNull($this->refusedVoucher($this->there('feed')->sole()->voucher));
        // Somebody else's shop is no choice.
        $this->sheet([$id => ['feed' => '1', 'from' => (string) Str::uuid()]])->assertSessionHasErrors('rows.'.$id);
    }

    public function test_the_same_feed_for_several_ponds_is_one_paper(): void
    {
        $big = $this->fish('বড় পুকুর', 20);
        $small = $this->fish('ছোট পুকুর', 10);
        $item = $this->feed('মাছের খাবার');
        $form = ['form_key' => (string) Str::uuid(), 'done_on' => $this->today, 'feed' => '১০', 'unit' => 'kg', 'from' => (string) $item->id, 'ponds' => [(string) $big->livestock_unit_id, (string) $small->livestock_unit_id], 'how' => 'size'];
        $this->get(route('panel.fish_daily.together'))->assertOk()->assertSee('বড় পুকুর')->assertSee('মাছের খাবার');
        $this->post(route('panel.fish_daily.together.store'), $form)->assertRedirect(route('panel.fish_daily.index'))->assertSessionHasNoErrors();
        $this->post(route('panel.fish_daily.together.store'), $form)->assertSessionHasNoErrors();

        $rows = $this->there('feed');
        $this->assertCount(2, $rows);
        $this->assertCount(1, $rows->pluck('voucher_id')->unique());
        $this->assertSame(['6.667', '3.333'], [number_format($this->there('feed', $big)->sole()->qty, 3), number_format($this->there('feed', $small)->sole()->qty, 3)]);
        $this->assertSame(90.0, $this->stock($item));
        $sums = [$this->balance('5981', operation: (string) $big->operation_id), $this->balance('5981', operation: (string) $small->operation_id)];
        $this->assertSame(50000, array_sum($sums));
        $this->assertSame($sums, [$this->there('feed', $big)->sole()->cost_paisa, $this->there('feed', $small)->sole()->cost_paisa]);
        $this->assertSame($sums[0], $this->balance('5981', (string) $big->unit->asset_id));
        $this->assertSame(10.0, array_sum(array_map(fn ($r) => Feed::kilos($r), $rows->all())));

        // On the sheet it is shown, not changed; its own page takes all of it back.
        $record = $this->there('feed', $big)->sole();
        $this->get(route('panel.fish_daily.index'))->assertOk()->assertSee(route('panel.livestock.records.show', $record))->assertSee('কয়েক পুকুরে একসাথে দেওয়া');
        $this->sheet([(string) $big->id => ['feed' => '99', 'was' => ['feed' => (string) $record->id]]])->assertSessionHas('success', __('fish_daily.nothing_new'));
        $this->get(route('panel.livestock.records.show', $record))->assertOk()->assertSee(__('livestock.together_ponds', ['n' => '২']));
        $this->post(route('panel.livestock.records.cancel', $record), ['reason' => 'ভুল করে লেখা হয়েছিল'])->assertSessionHasNoErrors();
        $this->assertCount(0, $this->there('feed'));
        $this->assertSame([100.0, 0], [$this->stock($item), $this->balance('5981')]);
        $this->assertSame('cancelled', $this->refused(fn () => Records::cancel($record->fresh(), 'আবার', null)));
    }

    public function test_bags_bought_for_several_ponds_are_shared_to_the_paisa(): void
    {
        FarmChoices::save($this->business, ['bag_kg' => 25]);
        $ponds = [$this->fish('পুকুর ১', 7), $this->fish('পুকুর ২', 11), $this->fish('পুকুর ৩', 13)];
        $form = ['form_key' => (string) Str::uuid(), 'done_on' => $this->today, 'feed' => '1', 'unit' => 'bag', 'from' => 'bought', 'name' => 'স্টার্টার', 'cost' => '1700.01', 'pay' => 'now', 'payment_account_id' => $this->account('1010'), 'ponds' => array_map(fn ($b) => (string) $b->livestock_unit_id, $ponds), 'how' => 'size'];
        $this->post(route('panel.fish_daily.together.store'), ['how' => 'alike', 'ponds' => []] + $form)->assertSessionHasErrors('ponds');
        $this->post(route('panel.fish_daily.together.store'), $form)->assertSessionHasNoErrors();
        $rows = $this->there('feed');
        $this->assertSame([170001, 25.0], [(int) $rows->sum('cost_paisa'), round($rows->sum('qty'), 3)]);
        $this->assertSame([170001, -170001], [$this->balance('5981'), $this->balance('1010')]);
        $this->assertSame(1, Voucher::query()->where('voucher_type', 'expense')->count());
        $this->assertSame($rows->sum('cost_paisa'), array_sum(array_map(fn ($b) => $this->balance('5981', operation: (string) $b->operation_id), $ponds)));

        // Without the size of each pond it cannot be shared by size; another farm's pond is no choice.
        $bare = $this->fish('নতুন পুকুর', 0);
        $this->post(route('panel.fish_daily.together.store'), ['form_key' => (string) Str::uuid(), 'ponds' => [(string) $bare->livestock_unit_id, (string) $ponds[0]->livestock_unit_id]] + $form)->assertSessionHasErrors('how');
        $this->post(route('panel.fish_daily.together.store'), ['form_key' => (string) Str::uuid(), 'ponds' => [(string) Str::uuid()]] + $form)->assertSessionHasErrors('ponds');
        // A pond without fish is not fed.
        $empty = $this->water('খালি পুকুর', 5);
        $this->post(route('panel.fish_daily.together.store'), ['form_key' => (string) Str::uuid(), 'ponds' => [(string) $empty->id]] + $form)->assertSessionHasErrors('ponds');
        $this->assertCount(3, $this->there('feed'));
    }

    private function refusedVoucher(Voucher $voucher): ?string
    {
        try {
            Vouchers::reverse($voucher, 'ভুল হয়েছে তাই', (string) $this->user->id);
        } catch (\Throwable $e) {
            return $e->getMessage();
        }

        return null;
    }
}
