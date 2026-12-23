<?php

namespace App\Modules\Livestock\Tests;

use App\Models\Asset;
use App\Models\Operation;
use App\Modules\Assets\Support\AssetRegister;
use App\Modules\Assets\Support\AssetRuleException;
use App\Modules\Livestock\Models\LivestockBatch;
use App\Modules\Livestock\Models\LivestockUnit;
use App\Modules\Livestock\Support\Batches;
use App\Modules\Livestock\Support\Heads;
use App\Modules\Livestock\Support\Records;
use App\Modules\Livestock\Support\Units;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

/** M30.02 How many are alive: animals, batches, ponds. Added by hand (batch 25). */
class HeadsTest extends TestCase
{
    use LivestockSetup;
    use RefreshDatabase;

    public function test_an_animal_is_one_head_and_its_asset_follows(): void
    {
        $cow = $this->cow();
        $this->assertSame(['animal', 'AN-001', 1], [$cow->asset->asset_type, $cow->asset->code, Heads::of($cow)->alive]);

        // Not from the page of assets while it is alive.
        try {
            AssetRegister::changeStatus($cow->asset, Asset::SOLD, 'বিক্রি');
            $this->fail('closed');
        } catch (AssetRuleException) {
        }

        $id = Heads::take($cow, 1, 'sold', '2026-12-20', (string) $this->user->id, ['owner' => 'livestock_books']);
        $this->assertSame([0, 1, Asset::SOLD], [Heads::of($cow)->alive, Heads::of($cow)->sold, $cow->asset->refresh()->status]);
        $this->assertSame('gone', $this->refused(fn () => Heads::take($cow, 1, 'sold', '2026-12-21', null)));
        $this->assertSame('gone', $this->refused(fn () => $this->record($cow, 'milk', ['morning' => 2])));
        $row = \App\Modules\Livestock\Models\LivestockRecord::query()->findOrFail($id);
        $this->assertSame('from_books', $this->refused(fn () => Records::cancel($row, 'ভুল', null)));

        Heads::giveBack($id, 'ভুল বিক্রি', (string) $this->user->id);
        Heads::giveBack($id, 'ভুল বিক্রি', (string) $this->user->id);
        $this->assertSame([1, Asset::ACTIVE], [Heads::of($cow)->alive, $cow->asset->refresh()->status]);

        $this->record($cow, 'death', ['heads' => 1, 'cause' => 'জানা নেই']);
        $this->assertSame([0, 1, Asset::RETIRED], [Heads::of($cow)->alive, Heads::of($cow)->dead, $cow->asset->refresh()->status]);
    }

    public function test_the_number_is_never_below_zero_on_any_day(): void
    {
        $batch = $this->hens(100);
        $by = (string) $this->user->id;
        Heads::take($batch, 30, 'sold', '2026-12-20', $by, ['kg' => 45]);
        $this->record($batch, 'death', ['heads' => 5, 'done_on' => '2026-12-10']);
        $this->assertSame(65, Heads::of($batch)->alive);
        // 70 would do on the 11th, but then the sale of the 20th would have no birds.
        $this->assertSame('too_many', $this->refused(fn () => Heads::take($batch, 70, 'given', '2026-12-11', $by)));
        $more = Heads::put($batch, 20, 'bought', '2026-12-21', $by);
        $this->assertSame('too_many', $this->refused(fn () => Heads::take($batch, 80, 'sold', '2026-12-20', $by)));
        Heads::take($batch, 80, 'sold', '2026-12-21', $by);
        $this->assertSame('too_many', $this->refused(fn () => Heads::giveBack($more, 'ভুল কেনা', $by)));
        $this->assertSame([5, 110, 5], [Heads::of($batch)->alive, Heads::of($batch)->sold, Heads::of($batch)->dead]);
        $this->assertSame('day_future', $this->refused(fn () => Heads::take($batch, 1, 'sold', '2026-12-23', $by)));
        $this->assertSame('day_before', $this->refused(fn () => Heads::take($batch, 1, 'sold', '2026-11-30', $by)));
        $this->assertSame('batch_needed', $this->refused(fn () => Heads::take($batch->unit, 1, 'sold', '2026-12-21', $by)));
        $this->assertSame(5, Heads::of($batch->unit)->alive);
    }

    public function test_a_pond_has_one_cycle_with_its_kinds_of_fish(): void
    {
        $pond = $this->pond();
        $batch = $this->cycle($pond);
        $this->assertSame(['pond', 'fish_cycle', 'active', 33.0], [$pond->asset->asset_type, $batch->operation->operation_type, $batch->operation->status, (float) $pond->asset->typeAttribute('water_area')]);
        $kinds = $batch->kinds()->pluck('id', 'name');
        $heads = Heads::of($batch);
        $this->assertSame([400, true, 300], [$heads->alive, $heads->estimated, $heads->kinds[$kinds['রুই']]]);
        $this->assertSame('pond_running', $this->refused(fn () => $this->cycle($pond)));
        $this->assertSame('too_many_fish', $this->refused(fn () => Heads::take($batch, 150, 'sold', '2026-12-20', null, ['kind_id' => $kinds['কাতলা'], 'kg' => 90])));
        // Weighed, not counted.
        Heads::take($batch, 0, 'sold', '2026-12-20', null, ['kind_name' => 'রুই', 'kg' => 12]);
        $this->assertSame('heads', $this->refused(fn () => Heads::take($batch, 0, 'sold', '2026-12-20', null)));
        Heads::recount($batch, 280, '2026-12-20', null, ['kind_id' => $kinds['রুই']]);
        $this->assertSame([380, -20], [Heads::of($batch)->alive, Heads::of($batch)->counted]);

        $this->assertSame('still_there', $this->refused(fn () => Batches::finish($batch, '2026-12-21', null, null)));
        Batches::finish($batch, '2026-12-21', 'বাকি মাছ ধরা যায়নি', (string) $this->user->id);
        $batch->refresh();
        $this->assertSame([0, 'completed', null], [Heads::of($batch)->alive, Operation::query()->find($batch->operation_id)->status, $batch->running_pond_id]);
        $this->assertSame('batch_closed', $this->refused(fn () => $this->record($batch, 'feed', ['qty' => 5, 'unit' => 'kg'])));

        $next = $this->cycle($pond, ['starts_on' => '2026-12-22']);
        $this->assertSame('pond_running', $this->refused(fn () => Batches::reopen($batch, 'আবার চালু করতে হবে', (string) $this->user->id)));
        Batches::finish($next, '2026-12-22', 'ভুল করে শুরু করা', (string) $this->user->id);
        Batches::reopen($batch, 'আবার চালু করতে হবে', (string) $this->user->id);
        $this->assertSame([380, 'active'], [Heads::of($batch)->alive, $batch->refresh()->operation->status]);
    }

    public function test_forms_sent_twice_and_the_same_name(): void
    {
        $key = (string) Str::uuid();
        $first = $this->cow(['form_key' => $key]);
        $this->assertTrue($first->is($this->cow(['form_key' => $key])));
        $this->assertSame([1, 1], [LivestockUnit::query()->count(), Heads::of($first)->alive]);
        $this->assertSame('name_taken', $this->refused(fn () => $this->cow()));
        $calf = $this->cow(['name' => 'বাছুর', 'mother_unit_id' => $first->id, 'got' => 'born', 'got_on' => '2026-12-05']);
        $this->assertSame('mother', $this->refused(fn () => Units::update($first, ['name' => 'লালী', 'mother_unit_id' => $calf->id])));

        $batch = $this->hens(10, ['form_key' => $key]);
        $this->assertTrue($batch->is(Batches::open($batch->unit, ['form_key' => $key], null)));
        $this->assertSame(1, LivestockBatch::query()->count());
    }

    public function test_holders_and_what_goes_on_a_voucher(): void
    {
        $cow = $this->cow();
        $batch = $this->hens();
        $pond = $this->pond();
        $this->assertEqualsCanonicalizing(['u-'.$cow->id, 'b-'.$batch->id], array_keys(Units::options($this->business)));
        [$unit, $again] = Units::resolve($this->business, 'b-'.$batch->id);
        $this->assertTrue($unit->is($batch->unit) && $again->is($batch));
        $this->assertSame([['operation_id' => (string) $batch->operation_id], ['asset_id' => (string) $pond->asset_id]], [Units::dims($unit, $again), Units::dims($pond)]);

        foreach (['u-1', 'x', null, 'b-'.$cow->id] as $wrong) {
            $this->assertNull(Units::resolve($this->business, $wrong));
        }

        Units::remove($cow, 'ভুল করে যোগ করা', (string) $this->user->id);
        $this->assertSame(['b-'.$batch->id], array_keys(Units::options($this->business)));
    }

    public function test_a_pond_of_the_asset_register_is_taken_over_once(): void
    {
        $asset = AssetRegister::create('pond', ['name' => 'পুরানো পুকুর', 'ownership' => 'own'], ['water_area' => 20], $this->business);
        $data = ['form' => 'pond', 'kind' => 'fish', 'asset_id' => $asset->id, 'got' => 'had', 'got_on' => '2026-12-01'];
        $unit = Units::create($this->business, $data + ['form_key' => (string) Str::uuid()], null);
        $this->assertSame((string) $asset->id, (string) $unit->asset_id);
        $this->assertSame('asset_taken', $this->refused(fn () => Units::create($this->business, $data + ['form_key' => (string) Str::uuid()], null)));
    }
}
