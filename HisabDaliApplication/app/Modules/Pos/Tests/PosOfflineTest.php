<?php

namespace App\Modules\Pos\Tests;

use App\Models\BusinessModule;
use App\Modules\Notifications\Models\Notification;
use App\Modules\Pos\Models\PosStockConflict;
use App\Modules\Pos\Support\PosOfflineBill;
use App\Modules\Pos\Support\PosOutlets;
use App\Modules\Pos\Support\PosShifts;
use App\Modules\Pos\Support\StockConflicts;
use App\Modules\PriceLists\Support\PriceLists;
use App\Modules\Stock\Support\StockService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * M14.06 Bills made without internet, through POST /panel/api/sync/push:
 * saved once, never refused for stock, price kept, marks for price, total,
 * credit and shift, stock conflicts written, told and settled; the online
 * counter's own id; the catalogue and the service worker. Written by hand
 * (batch 10); not run in the build box (no vendor/).
 */
class PosOfflineTest extends PosTestCase
{
    private function push(array $data, ?string $id = null): \Illuminate\Testing\TestResponse
    {
        return $this->postJson(route('panel.api_sync_push'), ['changes' => [[
            'entity' => 'pos_bill', 'op' => 'create', 'client_uuid' => $id ?? (string) Str::uuid7(), 'client_time' => now()->toIso8601String(), 'data' => $data,
        ]]]);
    }

    private function offlineBill(array $over = []): array
    {
        return $this->bill($over + []) + ['outlet_id' => (string) $this->outlet->id, 'device_time' => now()->subHour()->toIso8601String(), 'device_total' => '220.00', 'slip_no' => 'OFF-1222-AB12'];
    }

    /** qty kg at ৳110, paid in full. */
    private function qty(string $qty): array
    {
        return [
            'items' => [['item_id' => $this->item->id, 'unit_id' => $this->kg(), 'qty' => $qty, 'rate' => '110']],
            'payments' => [['account_id' => $this->cash, 'amount' => (string) ((int) $qty * 110)]],
        ];
    }

    public function test_an_offline_bill_is_saved_once(): void
    {
        $id = (string) Str::uuid7();

        $this->push($this->offlineBill(), $id)->assertOk()->assertJsonPath('results.0.status', 'applied');
        $this->push($this->offlineBill(), $id)->assertOk()->assertJsonPath('results.0.status', 'duplicate');

        $this->assertSame(1, $this->sales()->count());
        $voucher = $this->sales()->firstOrFail();
        $this->assertSame($id, $voucher->client_uuid);
        $this->assertSame('pos', $voucher->origin);
        $this->assertSame(22000, (int) $voucher->total_paisa);
        $this->assertTrue($voucher->meta['pos']['offline']);
        $this->assertSame('OFF-1222-AB12', $voucher->meta['pos']['slip_no']);
        $this->assertSame([], PosOfflineBill::flagsOf($voucher));

        $this->get(route('panel.pos.offline'))->assertOk()->assertSee($voucher->number);
        $this->get(route('panel.pos.receipt', $voucher))->assertOk()->assertSee('OFF-1222-AB12');
    }

    public function test_the_counter_sends_its_own_id_too(): void
    {
        $id = (string) Str::uuid7();

        $first = $this->postJson(route('panel.pos.store', $this->outlet), $this->bill(['client_uuid' => $id]))->assertOk()->json('number');
        $again = $this->postJson(route('panel.pos.store', $this->outlet), $this->bill(['client_uuid' => $id]))->assertOk()->json('number');
        // The answer was lost and the browser kept the bill: the queue sends it again.
        $this->push($this->offlineBill(), $id)->assertOk()->assertJsonPath('results.0.status', 'duplicate');

        $this->assertSame($first, $again);
        $this->assertSame(1, $this->sales()->count());
    }

    public function test_a_shortage_posts_and_is_listed_told_and_settled(): void
    {
        // Online the same bill is refused; offline it already happened.
        $this->postJson(route('panel.pos.store', $this->outlet), $this->bill($this->qty('130')))->assertStatus(422);
        $this->push($this->offlineBill($this->qty('130') + ['auto_pay' => true]))->assertOk()->assertJsonPath('results.0.status', 'applied');

        $voucher = $this->sales()->firstOrFail();
        $this->assertContains(PosOfflineBill::STOCK_SHORT, $voucher->flags);
        $this->assertSame(-30000, StockService::onHand((string) $this->item->id, (string) $this->outlet->stock_location_id));

        $row = PosStockConflict::query()->firstOrFail();
        $this->assertSame(['130.000', '100.000', '30.000'], [$row->asked_qty, $row->had_qty, $row->short_qty]);
        $this->assertSame(PosStockConflict::STOCK, $row->kind);
        $this->assertTrue(Notification::query()->where('type', 'pos.stock_conflict')->where('user_id', $this->ownerId)->exists());

        $this->get(route('panel.pos_stock_conflicts.index'))->assertOk()->assertSee('মসুর ডাল');
        $this->get(route('panel.pos_stock_conflicts.show', $row))->assertOk()->assertSee($voucher->number);

        // Still below zero: "stock adjusted" is not true yet. Accepting needs a note.
        $this->put(route('panel.pos_stock_conflicts.update', $row), ['resolution' => 'adjusted'])->assertSessionHasErrors('resolution');
        $this->put(route('panel.pos_stock_conflicts.update', $row), ['resolution' => 'accepted'])->assertSessionHasErrors('note');
        $this->put(route('panel.pos_stock_conflicts.update', $row), ['resolution' => 'accepted', 'note' => 'পুরোনো মজুদ লেখা ছিল না'])->assertSessionHasNoErrors();
        $this->assertSame(PosStockConflict::SETTLED, $row->refresh()->status);
        $this->put(route('panel.pos_stock_conflicts.update', $row), ['resolution' => 'accepted', 'note' => 'আবার'])->assertSessionHasErrors('resolution');
    }

    public function test_the_price_sold_at_stays_and_a_changed_price_and_total_are_marked(): void
    {
        $list = PriceLists::save($this->business, null, ['name' => 'খুচরা', 'kind' => 'retail', 'valid_from' => null, 'valid_to' => null, 'is_default' => true, 'active' => true, 'notes' => null], $this->ownerId);
        PriceLists::saveLines($this->business, $list, [['item_id' => (string) $this->item->id, 'unit_id' => $this->kg(), 'rate' => '120']], $this->ownerId);

        $this->push($this->offlineBill(['device_total' => '210.00']))->assertJsonPath('results.0.status', 'applied');

        $voucher = $this->sales()->firstOrFail();
        $this->assertSame(22000, (int) $voucher->total_paisa);
        $this->assertSame([PosOfflineBill::PRICE, PosOfflineBill::TOTAL], PosOfflineBill::flagsOf($voucher));
        $this->assertSame('120.00', $voucher->meta['pos']['price_differs'][0]['now']);
        $this->assertSame('110.00', $voucher->meta['pos']['price_differs'][0]['sold']);
    }

    public function test_over_the_credit_limit_is_marked_not_refused(): void
    {
        $party = $this->customer();
        $party->forceFill(['credit_limit_paisa' => 10000])->save();
        $due = $this->bill(['party_id' => (string) $party->id, 'payments' => []]);

        $this->push($due + ['outlet_id' => (string) $this->outlet->id, 'device_time' => now()->toIso8601String(), 'device_total' => '220.00'])->assertJsonPath('results.0.status', 'applied');
        $this->assertContains('over_credit_limit', $this->sales()->firstOrFail()->flags);
    }

    public function test_what_cannot_be_saved_is_answered_with_the_reason(): void
    {
        // A walk-in with a due.
        $this->push($this->offlineBill(['payments' => [['account_id' => $this->cash, 'amount' => '100']]]))
            ->assertJsonPath('results.0.status', 'rejected')->assertJsonPath('results.0.error_code', 'VALIDATION_FAILED');
        $this->push(['device_time' => 'x'] + $this->offlineBill())->assertJsonPath('results.0.status', 'rejected');
        $this->push(['outlet_id' => (string) Str::uuid7()] + $this->offlineBill())->assertJsonPath('results.0.status', 'rejected');

        // A person who is not on the outlet's list.
        $listed = $this->signInStaff($this->business, 'data_entry');
        PosOutlets::setStaff($this->business, $this->outlet, [(string) $listed->id], $this->ownerId);
        $this->signInStaff($this->business, 'data_entry');
        $this->push($this->offlineBill())->assertJsonPath('results.0.status', 'rejected');

        // A role without the POS key.
        $this->signInStaff($this->business, 'viewer');
        $this->push($this->offlineBill())->assertJsonPath('results.0.error_code', 'FORBIDDEN');

        $this->assertSame(0, $this->sales()->count());
    }

    public function test_device_time_gives_the_day_and_the_shift(): void
    {
        $this->travelTo(now('Asia/Dhaka')->setTime(12, 0));
        $made = now()->subDay();

        $this->travelTo($made->copy()->subHour());
        $shift = PosShifts::open($this->business, $this->outlet, 0, null, $this->ownerId);
        $this->travelTo($made->copy()->addHour());
        PosShifts::close($this->business, $shift, ['counted_paisa' => 0, 'expected_seen_paisa' => 0], $this->ownerId);
        $this->travelTo($made->copy()->addDay());

        $this->push(['device_time' => $made->toIso8601String()] + $this->offlineBill())->assertJsonPath('results.0.status', 'applied');
        $voucher = $this->sales()->firstOrFail();
        $this->assertSame($made->copy()->timezone('Asia/Dhaka')->toDateString(), $voucher->voucher_date->toDateString());
        $this->assertSame((string) $shift->id, $voucher->meta['pos']['shift_id']);
        $this->assertContains(PosOfflineBill::SHIFT_CLOSED, $voucher->flags);
        $this->get(route('panel.pos_shifts.show', $shift))->assertOk()->assertViewHas('late', ['count' => 1, 'total' => 22000]);

        // A clock that cannot be right: today, and a mark.
        $this->push(['device_time' => now()->addYear()->toIso8601String()] + $this->offlineBill())->assertJsonPath('results.0.status', 'applied');
        $this->assertSame(1, $this->sales()->whereJsonContains('flags', PosOfflineBill::CLOCK)->count());
    }

    public function test_the_stock_rule_in_numbers(): void
    {
        $this->assertNull(StockConflicts::shortfall(2000, 0));
        $this->assertSame(['had' => 3000, 'short' => 2000, 'kind' => 'stock'], StockConflicts::shortfall(5000, -2000));
        $this->assertSame(['had' => 0, 'short' => 5000, 'kind' => 'stock'], StockConflicts::shortfall(5000, -9000));
        // Goods kept for online orders (M09.05): enough in the store, but not free.
        $this->assertSame(['had' => 3000, 'short' => 2000, 'kind' => 'online'], StockConflicts::shortfall(5000, 1000, 3000));
    }

    public function test_catalogue_worker_and_counter_page(): void
    {
        $data = $this->getJson(route('panel.pos.catalogue', $this->outlet))->assertOk()->json();
        $this->assertSame($this->ownerId, $data['user_id']);
        $this->assertSame(11000, $data['items'][$this->item->id]['sell']);
        $this->assertArrayHasKey('retail', $data['prices']['order']);
        $this->assertArrayHasKey($this->cash, $data['accounts']);

        $this->get(route('panel.pos.worker'))->assertOk()->assertHeader('Service-Worker-Allowed', '/panel/pos')->assertSee('hisab-pos-v1', false);
        $this->get(route('panel.pos.screen', $this->outlet))->assertOk()->assertSee('HisabPos', false);
        $this->get(route('panel.pos.settings'))->assertOk();
    }

    /** Batch 39: a shop that sells no books gets the catalogue it had, also when rows of a book shop are left from before. */
    public function test_a_shop_without_books_sees_nothing_of_them(): void
    {
        $id = (string) $this->item->id;
        $by = ['business_id' => $this->business->id, 'created_at' => now(), 'updated_at' => now()];
        DB::table('book_goods')->insert($by + ['id' => (string) Str::uuid7(), 'item_id' => $id, 'kind' => 'book', 'year' => 2024, 'isbn' => '9780306406157']);
        DB::table('small_keys')->insert($by + ['id' => (string) Str::uuid7(), 'item_id' => $id, 'unit_id' => $this->kg(), 'place' => 1, 'colour' => 'gray', 'loose' => false]);
        $data = $this->getJson(route('panel.pos.catalogue', $this->outlet))->assertOk()->json();
        $this->assertSame([], $data['keys']);
        $this->assertSame(['name', 'name_en', 'code', 'units', 'unit', 'sell', 'stocked', 'on_hand', 'vat'], array_keys($data['items'][$id]));
        $this->assertSame('মসুর ডাল', $data['items'][$id]['name']);
        $this->get(route('panel.pos.screen', $this->outlet))->assertOk()->assertDontSee('data-small-keys hidden', false)->assertDontSee('9780306406157');
        $this->get(route('panel.items.show', $id))->assertOk()->assertDontSee('book_goods');

        // With the module on they are there again.
        BusinessModule::updateOrCreate(['business_id' => $this->business->getKey(), 'module' => 'M66'], ['enabled' => true]);
        $data = $this->getJson(route('panel.pos.catalogue', $this->outlet))->assertOk()->json();
        $this->assertSame([1, '9780306406157', 'মসুর ডাল (২০২৪)'], [count($data['keys']), $data['items'][$id]['isbn'], $data['items'][$id]['name']]);
        $this->get(route('panel.pos.screen', $this->outlet))->assertOk()->assertSee('data-small-keys hidden', false);
    }
}
