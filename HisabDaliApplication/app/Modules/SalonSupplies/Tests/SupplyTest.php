<?php

namespace App\Modules\SalonSupplies\Tests;

use App\Models\ProductCategory;
use App\Models\Unit;
use App\Models\User;
use App\Models\Voucher;
use App\Modules\DataExports\Support\ExportSets;
use App\Modules\Items\Models\Item;
use App\Modules\Ledger\Support\Posting;
use App\Modules\SalonBills\Models\SalonBill;
use App\Modules\SalonBills\Support\Bills;
use App\Modules\SalonCommission\Tests\CommissionSetup;
use App\Modules\SalonServices\Database\Seeders\SalonDemoSeeder;
use App\Modules\SalonServices\Support\SalonSettings;
use App\Modules\SalonSupplies\Models\SalonUse;
use App\Modules\SalonSupplies\Support\Recipes;
use App\Modules\SalonSupplies\Support\SupplyException;
use App\Modules\SalonSupplies\Support\SupplySums;
use App\Modules\SalonSupplies\Support\Usage;
use App\Modules\Stock\Support\Adjustments;
use App\Modules\Stock\Support\StockException;
use App\Modules\Stock\Support\Stores;
use App\Modules\Vouchers\Support\VoucherException;
use App\Modules\Vouchers\Support\Vouchers;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Tests\TestCase;

/** M42.05 What a service uses up: asked, by itself, missing in the stock, undone, by hand, and the sums; and the pages. Added by hand (batch 26). */
class SupplyTest extends TestCase
{
    use CommissionSetup;
    use RefreshDatabase;

    /** Shampoo by the litre at ৳600, so 1 ml is 60 paisa. */
    private function shampoo(string $litres = '1', string $name = 'শ্যাম্পু'): Item
    {
        $item = new Item;
        $item->forceFill(['business_id' => $this->salon->id, 'item_type' => 'goods', 'name' => $name, 'category_id' => ProductCategory::query()->where('status', 'active')->value('id'), 'base_unit_id' => $this->unit('litre'), 'track_stock' => true, 'track_lots' => false])->save();
        $litres === '0' || $this->stockIn($item, $litres);

        return $item->refresh();
    }

    private function stockIn(Item $item, string $litres): void
    {
        Adjustments::create($this->salon, 'adjust_in', ['item_id' => $item->id, 'store_id' => (string) Stores::ensureDefault($this->salon)->id, 'qty' => $litres, 'unit_id' => $this->unit('litre'), 'rate' => '600', 'date' => '2026-12-01', 'reason' => 'পরীক্ষার মাল এলো'], Posting::ONLINE, $this->salonOwner->id);
    }

    private function unit(string $key): string
    {
        return (string) Unit::query()->where('key', $key)->value('id');
    }

    private function takes(Item $item, string $ml, $service = null): void
    {
        Recipes::save($service ?? $this->haircut, [['item_id' => $item->id, 'qty' => $ml, 'unit_id' => $this->unit('ml')]], (string) $this->salonOwner->id);
    }

    private function mode(string $mode): void
    {
        SalonSettings::save($this->salon, ['supplies' => $mode]);
    }

    private function held(Item $item): float
    {
        return (float) DB::table('stock_balances')->where('item_id', $item->id)->sum('qty_base');
    }

    private function use(SalonBill $bill): SalonUse
    {
        return SalonUse::query()->where('salon_bill_id', $bill->id)->with('lines')->sole();
    }

    public function test_it_asks_first_and_takes_what_was_really_used(): void
    {
        $item = $this->shampoo();
        $this->takes($item, '10');
        $bill = $this->bill([[$this->haircut, $this->shirin], [$this->facial, $this->mitu]]);
        $use = $this->use($bill);
        $this->assertSame(['ask', 1, '10.000', 1.0], [$use->state, $use->lines->count(), $use->lines[0]->qty, $this->held($item)]);

        $this->put(route('panel.salon_supplies.confirm', $use))->assertStatus(405);
        $this->post(route('panel.salon_supplies.confirm', $use), ['qty' => [$use->lines[0]->id => '১৫']])->assertSessionHasNoErrors()->assertRedirect();
        $use = $this->use($bill);
        $this->assertSame(['done', 0.985, 900, 900, -59100], [$use->state, $this->held($item), $use->lines[0]->cost_paisa, $this->balance('5989'), -$this->balance('1200')]);
        $voucher = $use->lines[0]->voucher;
        $this->assertStringStartsWith('SU-', $voucher->number);
        $this->assertSame('2026-12-22', $voucher->voucher_date->toDateString());

        // Its voucher goes only with the use; the use can be written again.
        try {
            Vouchers::reverse($voucher, 'আলাদা করে ফেরত নেওয়া', (string) $this->salonOwner->id);
            $this->fail('reversed alone');
        } catch (VoucherException $e) {
            $this->assertSame(__('salon_supplies.errors.from_use'), $e->getMessage());
        }

        Usage::undo($use, 'ভুল পরিমাণ লেখা হয়েছে', (string) $this->salonOwner->id);
        $this->assertSame(['ask', 1.0, 0], [$this->use($bill)->state, $this->held($item), $this->balance('5989')]);
        Usage::skip($this->use($bill), (string) $this->salonOwner->id);
        $this->assertSame(['skipped', 1.0], [$this->use($bill)->state, $this->held($item)]);
    }

    public function test_by_itself_and_back_with_the_bill_from_the_sales_page(): void
    {
        $item = $this->shampoo();
        $this->takes($item, '10');
        $this->mode('auto');
        $bill = $this->bill([[$this->haircut, $this->shirin], [$this->haircut, $this->mitu]]);
        $this->assertSame(['done', 0.98, 1200], [$this->use($bill)->state, $this->held($item), $this->balance('5989')]);
        Vouchers::reverse($bill->voucher, 'বিলটাই ভুল ছিল আসলে', (string) $this->salonOwner->id);
        $this->assertSame(['undone', 1.0, 0], [$this->use($bill)->state, $this->held($item), $this->balance('5989')]);

        $this->mode('off');
        $quiet = $this->bill([[$this->haircut, $this->shirin]]);
        $this->assertSame([0, 0], [SalonUse::query()->where('salon_bill_id', $quiet->id)->count(), $this->balance('5989')]);
    }

    public function test_a_bill_is_never_stopped_by_a_missing_item(): void
    {
        $shampoo = $this->shampoo();
        $gel = $this->shampoo('0', 'জেল');
        Recipes::save($this->haircut, [['item_id' => $shampoo->id, 'qty' => '10', 'unit_id' => $this->unit('ml')], ['item_id' => $gel->id, 'qty' => '5', 'unit_id' => $this->unit('ml')]], (string) $this->salonOwner->id);
        $this->mode('auto');
        $bill = $this->bill([[$this->haircut, $this->shirin]]);
        $use = $this->use($bill);
        $this->assertSame([SalonBill::OPEN, 'short', ['taken', 'short'], 0.99], [$bill->state, $use->state, $use->lines->pluck('state')->all(), $this->held($shampoo)]);
        $this->get(route('panel.salon_supplies.index'))->assertOk()->assertSee('মজুদ মিলিয়ে নিন')->assertSee('স্টকে যথেষ্ট নেই');

        // The purchase was written later: the rest goes out, what went before stays.
        $this->stockIn($gel, '0.5');
        $this->post(route('panel.salon_supplies.confirm', $use))->assertSessionHas('success');
        $this->assertSame(['done', 0.99, 0.495, 2], [$this->use($bill)->state, $this->held($shampoo), $this->held($gel), Voucher::query()->where('voucher_type', 'salon_use')->count()]);
        $this->post(route('panel.salon_supplies.confirm', $use))->assertSessionHasErrors('form');
        Bills::reverse($bill, 'গ্রাহক সেবা নেননি আসলে', (string) $this->salonOwner->id);
        $this->assertSame([1.0, 0.5, 0], [$this->held($shampoo), $this->held($gel), $this->balance('5989')]);
    }

    public function test_a_package_takes_what_its_services_take(): void
    {
        $item = $this->shampoo();
        $this->takes($item, '10');
        $this->takes($item, '30', $this->facial);
        $bill = $this->bill([[$this->bridal, $this->shirin]]);
        $this->assertSame(['10.000', '30.000'], $this->use($bill)->lines->pluck('qty')->sort()->values()->all());
        $this->takes($item, '100', $this->bridal);
        $this->assertSame(['100.000'], $this->use($this->bill([[$this->bridal, $this->shirin]]))->lines->pluck('qty')->all());
    }

    public function test_by_hand_and_the_sums(): void
    {
        $item = $this->shampoo();
        $this->takes($item, '10');
        $this->mode('auto');
        $this->bill([[$this->haircut, $this->shirin]]);
        $send = fn (array $data) => $this->post(route('panel.salon_supplies.store'), $data + ['form_key' => (string) Str::uuid(), 'day' => '2026-12-22', 'rows' => [['item_id' => $item->id, 'qty' => '২০', 'unit_id' => $this->unit('ml')], ['item_id' => '', 'qty' => '']]]);
        $key = (string) Str::uuid();
        $send(['form_key' => $key, 'note' => 'বোতল খোলা'])->assertSessionHasNoErrors();
        $send(['form_key' => $key])->assertSessionHasNoErrors();
        $this->assertSame(0.97, $this->held($item));
        $send(['rows' => [['item_id' => $item->id, 'qty' => '5']]])->assertSessionHasErrors('rows.0.unit_id');
        $send(['rows' => [['item_id' => $item->id, 'qty' => '0']]])->assertSessionHasErrors('rows.0.qty');
        $send(['rows' => []])->assertSessionHasErrors('rows');
        $send(['rows' => [['item_id' => $item->id, 'qty' => '5', 'unit_id' => $this->unit('litre')]]])->assertSessionHas('error');
        $this->assertSame([0.97, 2], [$this->held($item), SalonUse::query()->count()]);

        $row = SupplySums::byItem($this->salon, '2026-12-01', '2026-12-31')[0];
        $this->assertEqualsWithDelta([0.01, 0.01, 0.02, 0.0, 1.0, 0.97], [$row['planned'], $row['by_bill'], $row['by_hand'], $row['missing'], $row['corrected'], $row['held']], 0.0001);
        $this->assertSame(1800, $row['cost']);
        $services = SupplySums::byService($this->salon, '2026-12-01', '2026-12-31');
        $this->assertSame([[0, 1200], [20000, 600]], array_map(fn ($r) => [$r['income'], $r['cost']], $services));
        $this->assertSame([['শিরিন আক্তার', 20000, 600], ['কারও নামে নয়', 0, 1200]], array_map(fn ($r) => [$r['name'], $r['income'], $r['cost']], SupplySums::byStaff($this->salon, '2026-12-01', '2026-12-31')));
        $this->assertSame([['2026-12', 2, 1800, 20000]], array_map(fn ($r) => [$r['month'], $r['uses'], $r['cost'], $r['income']], SupplySums::byMonth($this->salon, '2026-01-01', '2026-12-31')));
    }

    public function test_what_cannot_be_written(): void
    {
        $item = $this->shampoo();
        $owner = (string) $this->salonOwner->id;
        $why = function (\Closure $do) {
            try {
                $do();
            } catch (SupplyException $e) {
                return $e->reason;
            }

            return null;
        };
        $row = ['item_id' => $item->id, 'qty' => '10', 'unit_id' => $this->unit('ml')];
        $this->assertSame('same_item', $why(fn () => Recipes::save($this->haircut, [$row, $row], $owner)));
        $this->assertSame('unit', $why(fn () => Recipes::save($this->haircut, [['unit_id' => $this->unit('gram')] + $row], $owner)));
        $this->assertSame('too_little', $why(fn () => Recipes::save($this->haircut, [['qty' => '0.1'] + $row], $owner)));
        $this->assertSame('item', $why(fn () => Recipes::save($this->haircut, [['item_id' => $this->facial->item_id] + $row], $owner)));
        $this->expectException(StockException::class);
        Usage::hand($this->salon, ['day' => '2026-12-22', 'rows' => [['qty' => '2000'] + $row], 'key' => (string) Str::uuid()], $owner);
    }

    public function test_the_pages_rights_and_english(): void
    {
        $this->get(route('panel.salon_supplies.index'))->assertOk()->assertSee('এখনো লেখা হয়নি');
        $this->get(route('panel.salon_supplies.create'))->assertOk()->assertSee('স্টকে রাখা কোনো পণ্য নেই');
        $this->get(route('panel.salon_supplies.report'))->assertOk();
        $item = $this->shampoo();
        $this->get(route('panel.salon_supplies.services.edit', $this->haircut))->assertOk()->assertSee('শ্যাম্পু')->assertSee('মিলি');
        $this->put(route('panel.salon_supplies.services.save', $this->haircut), ['rows' => [['item_id' => $item->id, 'qty' => '১০', 'unit_id' => $this->unit('ml')], ['item_id' => '', 'qty' => '']]])->assertSessionHasNoErrors()->assertRedirect(route('panel.salon_supplies.services'));
        $this->get(route('panel.salon_supplies.services'))->assertOk()->assertSee('১০ মিলি');
        $bill = $this->bill([[$this->haircut, $this->shirin]]);
        $use = $this->use($bill);
        $this->put(route('panel.salon_supplies.mode'), ['supplies' => 'x'])->assertSessionHasErrors('supplies');
        $this->put(route('panel.salon_supplies.mode'), ['supplies' => 'auto'])->assertSessionHasNoErrors();
        $this->bill([[$this->haircut, $this->shirin]]);
        $this->get(route('panel.salon_bills.show', $bill))->assertOk()->assertSee('এই কসমেটিক্স লেগেছে?');
        $done = SalonUse::query()->where('state', 'done')->sole();
        $this->get(route('panel.vouchers.show', $done->lines()->first()->voucher_id))->assertOk()->assertSee(route('panel.salon_supplies.show', $done), false);

        foreach (['bn', 'en'] as $lang) {
            $this->withSession(['locale' => $lang]);
            app()->setLocale($lang);

            foreach ([route('panel.salon_supplies.index'), route('panel.salon_supplies.index', ['show' => 'all']), route('panel.salon_supplies.show', $use), route('panel.salon_supplies.show', $done), route('panel.salon_supplies.create'), route('panel.salon_supplies.services'), route('panel.salon_supplies.services.edit', $this->haircut),
                ...array_map(fn (string $by) => route('panel.salon_supplies.report', ['by' => $by]), SupplySums::BY), route('panel.salon_supplies.report', ['by' => 'service', 'export' => 'csv']), route('panel.salon_supplies.report', ['export' => 'pdf'])] as $url) {
                $html = $this->get($url.(str_contains($url, '?') ? '&' : '?').'lang='.$lang)->assertOk();
                $text = $html->baseResponse instanceof StreamedResponse ? $html->streamedContent() : (string) $html->getContent();
                $this->assertSame(0, preg_match('/\b(salon_supplies|salon_services|reports|ui)\.[a-z_]+(\.[a-z_]+)*/', strip_tags((string) preg_replace('/<(script|style)\b.*?<\/\1>/s', '', $text)), $m), $url.' '.($m[0] ?? ''));
            }
        }

        // The person at the counter says yes; what a service takes and how it is written is not for them.
        $this->asSalonStaff('data_entry');
        $this->get(route('panel.salon_supplies.index'))->assertOk()->assertDontSee('/services/'.$this->haircut->id, false);
        $this->put(route('panel.salon_supplies.mode'), ['supplies' => 'off'])->assertForbidden();
        $this->post(route('panel.salon_supplies.skip', $use), ['from' => 'bill'])->assertRedirect(route('panel.salon_bills.show', $bill));
        $this->asSalonStaff('viewer');
        $this->get(route('panel.salon_supplies.index'))->assertOk();
        $this->post(route('panel.salon_supplies.undo', $use), ['reason' => 'ভুল লেখা হয়েছিল এটা'])->assertForbidden();

        // Another business sees nothing of it.
        ['user' => $other, 'business' => $elsewhere] = $this->signInOwner('salon');
        $this->get(route('panel.salon_supplies.show', $use))->assertNotFound();
        $this->get(route('panel.salon_supplies.services.edit', $this->haircut))->assertNotFound();
        $this->post(route('panel.salon_supplies.store'), ['form_key' => (string) Str::uuid(), 'day' => '2026-12-22', 'rows' => [['item_id' => $item->id, 'qty' => '1', 'unit_id' => $this->unit('ml')]]])->assertSessionHasErrors('rows.0.item_id');
    }

    public function test_the_demo_salon_has_rules_and_uses_and_can_run_again(): void
    {
        $owner = User::factory()->create(['mobile' => '+8801711000001']);
        $this->seed(SalonDemoSeeder::class);
        $counts = fn () => array_map(fn (string $t) => DB::table($t)->whereIn('business_id', DB::table('businesses')->where('owner_id', $owner->id)->select('id'))->count(), ['salon_commission_rules', 'salon_service_supplies', 'salon_uses']);
        $first = $counts();
        $this->assertSame([3, 3], array_slice($first, 0, 2));
        $this->assertGreaterThan(0, $first[2]);
        $this->seed(SalonDemoSeeder::class);
        $this->assertSame($first, $counts());
    }

    public function test_the_tables_are_in_the_copy_of_the_business(): void
    {
        $sets = collect(ExportSets::business($this->salon)['sets'])->pluck('key')->all();

        foreach (['salon_commission_rules', 'salon_commission_sheets', 'salon_uses', 'salon_use_lines', 'salon_service_supplies'] as $table) {
            $this->assertContains($table, $sets);
        }
    }
}
