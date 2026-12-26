<?php

namespace App\Modules\PoultryDaily\Tests;

use App\Modules\FeedDealers\Support\Dealers;
use App\Modules\Livestock\Models\LivestockBatch;
use App\Modules\Livestock\Models\LivestockRecord;
use App\Modules\PoultryEggs\Support\EggSheet;
use App\Modules\PoultryFlocks\Tests\PoultrySetup;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/** M57 What a helper may not see or change on a poultry farm, and values no form would send. Added by hand (batch 35, review). */
class PoultryPrivacyTest extends TestCase
{
    use PoultrySetup;
    use RefreshDatabase;

    private const DAY = '2026-12-22';

    public function test_a_helper_sees_no_cost_of_feed(): void
    {
        $batch = $this->flock();
        $feed = $this->record($batch, 'feed', ['name' => 'স্টার্টার', 'qty' => '100', 'unit' => 'kg', 'source' => 'bought', 'cost_paisa' => 680000, 'pay' => 'now', 'payment_account_id' => $this->account('1010')]);
        $pages = [route('panel.livestock.records.show', $feed), route('panel.livestock.records.index', ['of' => 'b-'.$batch->id]), route('panel.livestock.batches.show', $batch)];
        $this->get($pages[1])->assertOk()->assertSee('৳৬,৮০০');
        $this->signInStaff($this->business, 'data_entry');
        foreach ($pages as $url) {
            $this->get($url)->assertOk()->assertSee('স্টার্টার')->assertDontSee('৳')->assertDontSee('৬,৮০০');
        }
    }

    public function test_a_helper_changes_only_the_eggs_he_wrote(): void
    {
        $batch = $this->flock(['use' => 'layer']);
        $save = fn (string $time, array $row) => $this->from(route('panel.poultry_eggs.index'))->post(route('panel.poultry_eggs.store'), ['day' => self::DAY, 'rows' => [(string) $batch->id => [$time => $row]]]);
        $there = fn (string $time) => EggSheet::records($this->business, self::DAY, self::DAY)->first(fn (LivestockRecord $r) => $r->detail('time') === $time);
        $save('morning', ['trays' => '3', 'seen' => ''])->assertSessionHasNoErrors();
        $seen = (string) $there('morning')->id;

        $this->signInStaff($this->business, 'data_entry');
        $save('morning', ['trays' => '৪', 'seen' => $seen])->assertSessionHasErrors("rows.{$batch->id}.morning.loose");
        $save('morning', ['seen' => $seen])->assertSessionHasErrors("rows.{$batch->id}.morning.loose");
        $this->assertSame(90, (int) $there('morning')->qty);
        $this->get(route('panel.poultry_eggs.index'))->assertOk();
        // The same number is no change, and his own he puts right.
        $save('morning', ['trays' => '৩', 'seen' => $seen])->assertSessionHasNoErrors();
        $save('evening', ['loose' => '৭', 'seen' => ''])->assertSessionHasNoErrors();
        $save('evening', ['loose' => '৯', 'seen' => (string) $there('evening')->id])->assertSessionHasNoErrors();
        $this->assertSame([90, 9], [(int) $there('morning')->qty, (int) $there('evening')->qty]);
    }

    public function test_where_only_the_owner_takes_back_the_sheet_does_not_go_round_it(): void
    {
        $batch = $this->flock();
        $item = $this->feed();
        $this->signInStaff($this->business, 'manager');
        $this->sheet($batch, ['feed' => '10', 'from' => (string) $item->id])->assertSessionHasNoErrors();
        $was = ['feed' => (string) $this->fed($batch)->id];
        DB::table('businesses')->where('id', $this->business->id)->update(['settings' => json_encode(['reversal_needs_owner_approval' => true] + (array) $this->business->settings)]);
        $this->sheet($batch, ['feed' => '12', 'from' => (string) $item->id, 'was' => $was])->assertSessionHas('error', __('vouchers.owner_must_reverse'));
        $this->assertSame([10.0, 90.0], [(float) $this->fed($batch)->qty, $this->stock($item)]);
        // Water has no money on it.
        $this->sheet($batch, ['water' => '100'])->assertSessionHasNoErrors();
        $this->asMember($this->user, $this->business);
        $this->sheet($batch, ['feed' => '12', 'from' => (string) $item->id, 'was' => $was])->assertSessionHasNoErrors();
        $this->assertSame([12.0, 88.0], [(float) $this->fed($batch)->qty, $this->stock($item)]);
    }

    public function test_addresses_no_page_gives(): void
    {
        $this->flock();
        Dealers::add($this->business, ['party_name' => 'করিম ফিড'], (string) $this->user->id);
        $this->get(route('panel.feed_dealers.index').'?q[]=x')->assertOk()->assertSee('করিম ফিড');
        // Between the last day of a month and the first of the next stands no 32nd.
        $this->clockAt('2027-01-03 12:00');
        $this->get(route('panel.poultry_daily.index', ['day' => '2026-12-32']))->assertOk()->assertSee('value="2027-01-03"', false);
        $this->get(route('panel.poultry_daily.index', ['day' => '2026-12-31']))->assertOk()->assertSee('value="2026-12-31"', false);
    }

    /** @param array<string, mixed> $row */
    private function sheet(LivestockBatch $batch, array $row): TestResponse
    {
        return $this->from(route('panel.poultry_daily.index'))->post(route('panel.poultry_daily.store'), ['day' => self::DAY, 'rows' => [(string) $batch->id => $row], 'stock_location_id' => $this->store()]);
    }

    private function fed(LivestockBatch $batch): LivestockRecord
    {
        return LivestockRecord::query()->withoutGlobalScope('business')->standing()->where('livestock_batch_id', $batch->id)->where('kind', 'feed')->sole();
    }
}
