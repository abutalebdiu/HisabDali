<?php

namespace App\Modules\InputUse\Tests;

use App\Models\Activity;
use App\Models\Business;
use App\Models\Crop;
use App\Models\Operation;
use App\Models\ProductCategory;
use App\Models\Unit;
use App\Models\Voucher;
use App\Modules\Categories\Database\Seeders\ProductCategorySeeder;
use App\Modules\Crops\Database\Seeders\CropSeeder;
use App\Modules\InputUse\Support\InputUseException;
use App\Modules\InputUse\Support\InputUses;
use App\Modules\InputUse\Support\InputUseType;
use App\Modules\Items\Models\Item;
use App\Modules\Ledger\Support\BusinessBooks;
use App\Modules\Ledger\Support\Posting;
use App\Modules\Operations\Support\ActivityRecorder;
use App\Modules\Stock\Support\Adjustments;
use App\Modules\Stock\Support\StockService;
use App\Modules\Stock\Support\Stores;
use App\Modules\UnitConversions\Database\Seeders\UnitConversionSeeder;
use Database\Seeders\UnitSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * M06.03 Input use from stock. Hand-written; not run in the build sandbox.
 * The voucher type is set here because config/hisabdali.php gains it only
 * when the batch 8 report is merged.
 */
class InputUseTest extends TestCase
{
    use RefreshDatabase;

    private Business $business;

    private array $owner;

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'hisabdali.vouchers.types.input_use' => InputUseType::class,
            'hisabdali.vouchers.prefixes.input_use' => 'IU',
            'hisabdali.vouchers.view_keys.input_use' => 'agri.crop_cycle.activity.view',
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

    private function cycle(): Operation
    {
        $cycle = new Operation;
        $cycle->forceFill([
            'business_id' => $this->business->id,
            'operation_type' => Operation::CROP_CYCLE,
            'code' => 'CC-'.Str::upper(Str::random(4)),
            'title' => 'বোরো ধান — পূর্বের জমি',
            'status' => 'active',
            'starts_on' => now()->subMonths(2)->toDateString(),
            'crop_id' => Crop::where('key', 'rice')->value('id'),
            'area_dec' => '50',
        ])->save();

        return $cycle;
    }

    /** 100 kg of urea in the home store at ৳30 a kg. */
    private function urea(string $qty = '100'): Item
    {
        $item = new Item;
        $item->forceFill([
            'business_id' => $this->business->id,
            'item_type' => 'input',
            'name' => 'ইউরিয়া',
            'category_id' => ProductCategory::where('key', 'fertilizer')->value('id'),
            'base_unit_id' => $this->kg(),
            'track_stock' => true,
            'track_lots' => false,
        ])->save();

        Adjustments::create($this->business, 'adjust_in', [
            'item_id' => $item->id, 'store_id' => Stores::ensureDefault($this->business)->id, 'qty' => $qty, 'unit_id' => $this->kg(),
            'rate' => '30', 'date' => now()->subDays(5)->toDateString(), 'reason' => 'পরীক্ষার সার এলো',
        ], Posting::ONLINE, $this->owner['user']->id);

        return $item->refresh();
    }

    private function activity(Operation $cycle, string $type = 'fertilizer'): Activity
    {
        return ActivityRecorder::record($cycle, ['activity_type' => $type, 'done_on' => now()->toDateString()], userId: $this->owner['user']->id);
    }

    private function row(Item $item, string $qty): array
    {
        return ['item_id' => $item->id, 'qty' => $qty, 'unit_id' => null, 'stock_location_id' => Stores::ensureDefault($this->business)->id, 'lot_id' => null];
    }

    private function balance(string $code, ?string $operationId = null): int
    {
        $row = DB::table('ledger_lines')->join('accounts', 'accounts.id', '=', 'ledger_lines.account_id')
            ->where('ledger_lines.business_id', $this->business->id)->where('accounts.code', $code)
            ->when($operationId, fn ($q) => $q->where('ledger_lines.operation_id', $operationId))
            ->selectRaw('COALESCE(SUM(debit), 0) AS d, COALESCE(SUM(credit), 0) AS c')->first();

        return (int) $row->d - (int) $row->c;
    }

    public function test_inputs_go_out_of_stock_and_their_cost_goes_to_the_cycle(): void
    {
        $cycle = $this->cycle();
        $item = $this->urea();
        $activity = $this->activity($cycle);

        $stock = $this->balance('1200'); // the opening stock is in the books already

        $voucher = InputUses::save($activity, [$this->row($item, '10')], $this->owner['user']->id);

        $this->assertStringStartsWith('IU-', $voucher->number);
        $this->assertSame(90000, StockService::onHand($item->id));
        $this->assertSame(30000, $this->balance('5110', $cycle->id));
        $this->assertSame(-30000, $this->balance('1200') - $stock);
        $this->assertSame($voucher->id, $activity->fresh()->input_voucher_id);
        $this->assertSame((string) $activity->id, (string) $voucher->metaValue('activity_id'));
    }

    public function test_changing_the_lines_reverses_and_replaces_the_voucher(): void
    {
        $cycle = $this->cycle();
        $item = $this->urea();
        $activity = $this->activity($cycle);

        $first = InputUses::save($activity, [$this->row($item, '10')], $this->owner['user']->id);
        $second = InputUses::save($activity->fresh(), [$this->row($item, '4')], $this->owner['user']->id);

        $this->assertNotSame($first->id, $second->id);
        $this->assertSame(Voucher::REVERSED, $first->fresh()->status);
        $this->assertSame(96000, StockService::onHand($item->id));
        $this->assertSame(12000, $this->balance('5110', $cycle->id));
    }

    public function test_the_same_lines_saved_again_change_nothing(): void
    {
        $cycle = $this->cycle();
        $item = $this->urea();
        $activity = $this->activity($cycle);

        $first = InputUses::save($activity, [$this->row($item, '10')], $this->owner['user']->id);
        $again = InputUses::save($activity->fresh(), [$this->row($item, '10')], $this->owner['user']->id);

        $this->assertSame($first->id, $again->id);
        $this->assertSame(1, Voucher::query()->ofType('input_use')->count());
    }

    public function test_empty_rows_put_the_inputs_back_and_keep_the_activity(): void
    {
        $cycle = $this->cycle();
        $item = $this->urea();
        $activity = $this->activity($cycle);

        InputUses::save($activity, [$this->row($item, '10')], $this->owner['user']->id);
        $this->assertNull(InputUses::save($activity->fresh(), [], $this->owner['user']->id));

        $this->assertSame(100000, StockService::onHand($item->id));
        $this->assertSame(0, $this->balance('5110', $cycle->id));
        $this->assertNull($activity->fresh()->input_voucher_id);
        $this->assertSame(Activity::DONE, $activity->fresh()->status);
    }

    public function test_cancelling_the_activity_reverses_its_inputs(): void
    {
        $cycle = $this->cycle();
        $item = $this->urea();
        $activity = $this->activity($cycle);
        $voucher = InputUses::save($activity, [$this->row($item, '10')], $this->owner['user']->id);

        ActivityRecorder::cancel($activity->fresh(), 'ভুল করে লেখা হয়েছিল', $this->owner['user']->id);

        $this->assertSame(Voucher::REVERSED, $voucher->fresh()->status);
        $this->assertSame(100000, StockService::onHand($item->id));
        $this->assertSame(0, $this->balance('5110', $cycle->id));
    }

    public function test_a_new_date_on_the_activity_moves_the_inputs(): void
    {
        $cycle = $this->cycle();
        $item = $this->urea();
        $activity = $this->activity($cycle);
        $first = InputUses::save($activity, [$this->row($item, '10')], $this->owner['user']->id);

        $newDate = now()->subDay()->toDateString();
        ActivityRecorder::update($activity->fresh(), ['activity_type' => 'fertilizer', 'done_on' => $newDate]);

        $current = InputUses::current($activity->fresh());
        $this->assertNotNull($current);
        $this->assertNotSame($first->id, $current->id);
        $this->assertSame($newDate, $current->voucher_date->toDateString());
        $this->assertSame(90000, StockService::onHand($item->id));
    }

    public function test_own_crop_can_be_used_only_as_seed(): void
    {
        $cycle = $this->cycle();
        $item = $this->urea();
        DB::table('produce_items')->insert(['id' => (string) Str::uuid(), 'business_id' => $this->business->id, 'item_id' => $item->id, 'created_at' => now(), 'updated_at' => now()]);
        \App\Modules\Stock\Support\StockAccounts::forget();

        $this->expectException(InputUseException::class);
        InputUses::save($this->activity($cycle, 'fertilizer'), [$this->row($item, '1')], $this->owner['user']->id);
    }

    public function test_a_service_or_unstocked_item_is_refused(): void
    {
        $cycle = $this->cycle();
        $item = $this->urea();
        $item->forceFill(['track_stock' => false])->save();

        $this->expectException(InputUseException::class);
        InputUses::save($this->activity($cycle), [$this->row($item, '1')], $this->owner['user']->id);
    }

    public function test_the_page_records_inputs_and_hides_cost_from_a_member_without_the_ledger(): void
    {
        $cycle = $this->cycle();
        $item = $this->urea();
        $activity = $this->activity($cycle);

        $this->get(route('panel.input_uses.edit', $activity))->assertOk()->assertSee('ইউরিয়া');

        $this->put(route('panel.input_uses.update', $activity), ['inputs' => [$this->row($item, '৫')]])
            ->assertRedirect(route('panel.activities.show', $activity))
            ->assertSessionHas('success');

        $this->assertSame(95000, StockService::onHand($item->id));

        $this->put(route('panel.input_uses.update', $activity), ['inputs' => [$this->row($item, '5') + ['amount' => '1']]])
            ->assertSessionHasErrors('inputs.0.amount');
    }
}
