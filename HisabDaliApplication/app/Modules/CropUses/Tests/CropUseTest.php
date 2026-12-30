<?php

namespace App\Modules\CropUses\Tests;

use App\Models\Business;
use App\Models\Crop;
use App\Models\Operation;
use App\Models\Unit;
use App\Models\Voucher;
use App\Modules\Categories\Database\Seeders\ProductCategorySeeder;
use App\Modules\CropUses\Support\CropUseException;
use App\Modules\CropUses\Support\CropUses;
use App\Modules\CropUses\Support\CropUseType;
use App\Modules\Crops\Database\Seeders\CropSeeder;
use App\Modules\Harvests\Models\Harvest;
use App\Modules\Harvests\Support\HarvestService;
use App\Modules\InputUse\Support\InputUseType;
use App\Modules\Items\Models\Item;
use App\Modules\Ledger\Support\BusinessBooks;
use App\Modules\Ledger\Support\Posting;
use App\Modules\Parties\Models\Party;
use App\Modules\Stock\Support\StockService;
use App\Modules\Stock\Support\Stores;
use App\Modules\UnitConversions\Database\Seeders\UnitConversionSeeder;
use Database\Seeders\UnitSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * M08.05 Other use of crop. Hand-written; not run in the build sandbox.
 * The voucher type is set here because config/hisabdali.php gains it only
 * when the batch 8 report is merged; the page tests need the new keys
 * agri.harvest.other_use.* in Permissions::rows().
 */
class CropUseTest extends TestCase
{
    use RefreshDatabase;

    private Business $business;

    private array $owner;

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'hisabdali.vouchers.types.crop_other_use' => CropUseType::class,
            'hisabdali.vouchers.prefixes.crop_other_use' => 'OU',
            'hisabdali.vouchers.types.input_use' => InputUseType::class,
            'hisabdali.vouchers.prefixes.input_use' => 'IU',
        ]);

        $this->withoutVite();
        $this->seed([UnitSeeder::class, UnitConversionSeeder::class, ProductCategorySeeder::class, CropSeeder::class]);
        $this->owner = $this->signInOwner('farm');
        $this->business = $this->owner['business'];
        BusinessBooks::setUp($this->business);
    }

    private function kg(): string
    {
        return Unit::where('key', 'kg')->value('id');
    }

    /** A rice cycle with ৳10,000 of cost and 1,000 kg harvested (average ৳10 a kg); a landlord at 50% when $borga. */
    private function harvested(bool $borga = false): array
    {
        $party = null;
        if ($borga) {
            $party = new Party(['name' => 'হাসান আলী']);
            $party->forceFill(['business_id' => $this->business->id])->save();
        }

        $cycle = new Operation;
        $cycle->forceFill([
            'business_id' => $this->business->id,
            'operation_type' => Operation::CROP_CYCLE,
            'code' => 'CC-'.Str::upper(Str::random(4)),
            'title' => 'আমন ধান',
            'status' => 'active',
            'starts_on' => now()->subMonths(4)->toDateString(),
            'crop_id' => Crop::where('key', 'rice')->value('id'),
            'planned_qty' => '1000',
            'planned_qty_unit' => 'kg',
            'party_id' => $party?->id,
            'attributes' => $borga ? ['share_pct' => 50] : [],
        ])->save();

        Posting::post($this->business, now()->subMonth()->toDateString(), [
            '5110' => ['debit' => 1000000],
            '1010' => ['credit' => 1000000],
        ], ['type' => 'test_cost', 'id' => $cycle->id], dimensions: ['operation_id' => $cycle->id]);

        $harvest = HarvestService::create($this->business, [
            'operation_id' => $cycle->id, 'line_role' => Harvest::MAIN, 'qty' => '1000', 'unit_id' => $this->kg(),
            'store_id' => Stores::ensureDefault($this->business)->id, 'harvested_on' => now()->subDays(3)->toDateString(),
        ], userId: $this->owner['user']->id);

        return [$cycle, Item::withoutGlobalScope('business')->find($harvest->item_id)];
    }

    private function use(string $kind, Item $item, string $qty, array $extra = [], array $line = []): Voucher
    {
        return CropUses::record($this->business, $extra + [
            'use_kind' => $kind,
            'voucher_date' => now()->toDateString(),
            'lines' => [$line + ['item_id' => $item->id, 'stock_location_id' => Stores::ensureDefault($this->business)->id, 'qty' => $qty, 'unit_id' => $this->kg()]],
        ], $this->owner['user']->id);
    }

    private function balance(string $code, ?string $operationId = null): int
    {
        $row = DB::table('ledger_lines')->join('accounts', 'accounts.id', '=', 'ledger_lines.account_id')
            ->where('ledger_lines.business_id', $this->business->id)->where('accounts.code', $code)
            ->when($operationId, fn ($q) => $q->where('ledger_lines.operation_id', $operationId))
            ->selectRaw('COALESCE(SUM(debit), 0) AS d, COALESCE(SUM(credit), 0) AS c')->first();

        return (int) $row->d - (int) $row->c;
    }

    public function test_own_use_is_an_owner_drawing_at_the_average_cost(): void
    {
        [, $rice] = $this->harvested();

        $voucher = $this->use('own_use', $rice, '80');

        $this->assertStringStartsWith('OU-', $voucher->number);
        $this->assertSame(80000, (int) $voucher->total_paisa);
        $this->assertSame(80000, $this->balance('3020'));
        $this->assertSame(920000, StockService::onHand($rice->id));
        $this->assertSame('own_use_out', DB::table('stock_movements')->where('source_id', $voucher->id)->value('movement_type'));
    }

    public function test_seed_kept_moves_the_crop_into_a_new_seed_item_at_the_same_cost(): void
    {
        [, $rice] = $this->harvested();

        $voucher = $this->use('seed_kept', $rice, '40', [], ['seed_item_id' => 'new']);
        $seed = CropUses::seedItemFor($this->business, $rice);

        $this->assertNotNull($seed);
        $this->assertSame($rice->name.' (বীজ)', $seed->name);
        $this->assertSame('input', $seed->item_type);
        $this->assertSame(40000, StockService::onHand($seed->id));
        $this->assertSame(40000, $this->balance('1200'));
        $this->assertSame(0, $this->balance('3020'));

        // The next one finds the same seed item.
        $this->use('seed_kept', $rice, '10');
        $this->assertSame(1, Item::withoutGlobalScope('business')->where('name', $rice->name.' (বীজ)')->count());
        $this->assertSame((string) $seed->id, (string) data_get($voucher->lines()->first()->meta, 'seed_item_id'));
    }

    public function test_reversing_kept_seed_that_was_used_is_refused(): void
    {
        [, $rice] = $this->harvested();
        $voucher = $this->use('seed_kept', $rice, '40', [], ['seed_item_id' => 'new']);
        $seed = CropUses::seedItemFor($this->business, $rice);

        StockService::move($this->business, [[
            'item' => $seed, 'store' => Stores::ensureDefault($this->business), 'type' => 'consume_out', 'qty_base' => 10000,
        ]], ['type' => 'test', 'id' => (string) Str::uuid()], now()->toDateString());

        $this->expectException(CropUseException::class);
        CropUses::reverse($voucher, 'ভুল করে লেখা হয়েছিল', $this->owner['user']->id);
    }

    public function test_landlord_share_is_a_cost_of_the_cycle_and_counts_as_given(): void
    {
        [$cycle, $rice] = $this->harvested(true);

        $voucher = $this->use('landlord_share', $rice, '300', ['operation_id' => $cycle->id]);

        $this->assertSame((string) $cycle->party_id, (string) $voucher->party_id);
        $this->assertSame(300000, $this->balance('5175', $cycle->id));

        $share = CropUses::share($cycle->fresh());
        $this->assertSame(500000, $share['due']);
        $this->assertSame(300000, $share['given']);
        $this->assertSame(200000, $share['still']);

        $this->assertNotEmpty(CropUses::warnings($this->business, [
            'use_kind' => 'landlord_share', 'voucher_date' => now()->toDateString(), 'operation_id' => $cycle->id,
            'lines' => [['item_id' => $rice->id, 'stock_location_id' => Stores::ensureDefault($this->business)->id, 'qty' => '300', 'unit_id' => $this->kg()]],
        ]));
    }

    public function test_landlord_share_needs_a_borga_cycle(): void
    {
        [$cycle, $rice] = $this->harvested();

        $this->expectException(CropUseException::class);
        $this->use('landlord_share', $rice, '10', ['operation_id' => $cycle->id]);
    }

    public function test_donation_carries_the_lots_cycle_and_spoilage_needs_a_reason(): void
    {
        [$cycle, $rice] = $this->harvested();

        $this->use('donation', $rice, '20');
        $this->assertSame(20000, $this->balance('5240', $cycle->id));

        try {
            $this->use('spoilage', $rice, '40');
            $this->fail('spoilage without a reason was saved');
        } catch (CropUseException $e) {
            $this->assertSame('spoilage_reason', $e->rule);
        }

        $this->use('spoilage', $rice, '40', ['notes' => 'বৃষ্টিতে ভিজে পচে গেছে']);
        $this->assertSame(40000, $this->balance('5230', $cycle->id));
    }

    public function test_only_crops_can_be_used(): void
    {
        $this->harvested();
        $urea = new Item;
        $urea->forceFill([
            'business_id' => $this->business->id, 'item_type' => 'input', 'name' => 'ইউরিয়া',
            'category_id' => \App\Models\ProductCategory::where('key', 'fertilizer')->value('id'),
            'base_unit_id' => $this->kg(), 'track_stock' => true,
        ])->save();

        $this->expectException(CropUseException::class);
        $this->use('own_use', $urea, '1');
    }

    public function test_correct_reverses_and_points_to_the_old_one(): void
    {
        [, $rice] = $this->harvested();
        $old = $this->use('own_use', $rice, '80');

        $new = CropUses::correct($old, 'পরিমাণ ভুল লেখা হয়েছিল', [
            'use_kind' => 'own_use', 'voucher_date' => now()->toDateString(),
            'lines' => [['item_id' => $rice->id, 'stock_location_id' => Stores::ensureDefault($this->business)->id, 'qty' => '40', 'unit_id' => $this->kg()]],
        ], $this->owner['user']->id);

        $this->assertSame(Voucher::REVERSED, $old->fresh()->status);
        $this->assertSame((string) $old->id, (string) $new->ref_voucher_id);
        $this->assertSame(40000, $this->balance('3020'));
        $this->assertSame(960000, StockService::onHand($rice->id));
    }

    public function test_the_page_records_a_use_and_refuses_an_amount(): void
    {
        [, $rice] = $this->harvested();
        $store = Stores::ensureDefault($this->business)->id;

        $this->get(route('panel.crop_uses.create'))->assertOk();

        $this->post(route('panel.crop_uses.store'), [
            'use_kind' => 'own_use', 'voucher_date' => now()->toDateString(),
            'lines' => [['item_id' => $rice->id, 'stock_location_id' => $store, 'qty' => '২', 'unit_id' => Unit::where('key', 'maund')->value('id')]],
        ])->assertSessionHas('success');

        $this->assertSame(920000, StockService::onHand($rice->id));

        $this->post(route('panel.crop_uses.store'), [
            'use_kind' => 'own_use', 'voucher_date' => now()->toDateString(), 'total' => '1',
            'lines' => [['item_id' => $rice->id, 'stock_location_id' => $store, 'qty' => '1']],
        ])->assertSessionHasErrors('total');

        $this->get(route('panel.crop_uses.index'))->assertOk()->assertSee($rice->name);
    }

    /** Batch 51: at 2 at night in Dhaka it is still yesterday in UTC; today's date is right and tomorrow's is not. */
    public function test_today_can_be_written_in_the_hours_after_midnight(): void
    {
        [, $rice] = $this->harvested();
        $store = Stores::ensureDefault($this->business)->id;
        $form = fn (string $day) => ['use_kind' => 'own_use', 'voucher_date' => $day, 'lines' => [['item_id' => $rice->id, 'stock_location_id' => $store, 'qty' => '1']]];
        $this->travelTo(now('Asia/Dhaka')->addDays(2)->setTime(2, 0)->utc());
        $today = now('Asia/Dhaka');

        $this->post(route('panel.crop_uses.store'), $form($today->toDateString()))->assertSessionHasNoErrors()->assertSessionHas('success');
        $this->post(route('panel.crop_uses.store'), $form($today->copy()->addDay()->toDateString()))->assertSessionHasErrors('voucher_date');
    }
}
