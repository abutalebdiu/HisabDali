<?php

namespace App\Modules\PressStock\Tests;

use App\Modules\Items\Models\Item;
use App\Modules\PressJobs\Models\PressJob;
use App\Modules\PressJobs\Support\Jobs;
use App\Modules\PressStock\Support\PressGoods;
use App\Modules\Purchases\Support\Suppliers;
use App\Modules\Stock\Support\OpeningStock;
use App\Modules\Stock\Support\Stores;
use App\Modules\Vouchers\Support\Vouchers;
use Illuminate\Support\Facades\DB;

/** M46.04 Beside PressSetup and EstimateHelp: the offset paper in the stock (4 reams at ৳4 a sheet) and black ink (5 kg at ৳600). Added by hand (batch 29). */
trait PaperHelp
{
    protected Item $sheets;

    protected Item $ink;

    protected function setUpPaper(): void
    {
        $this->sheets = PressGoods::ofPaper($this->press, $this->offset, 500, 1);
        $this->ink = PressGoods::add($this->press, ['kind' => 'ink', 'name' => 'কালো কালি', 'unit' => 'kg']);
        $this->opening($this->sheets, '2000', '4');
        $this->opening($this->ink, '5', '600');
    }

    protected function opening(Item $item, string $qty, string $rate): void
    {
        OpeningStock::create($this->press, [['item_id' => (string) $item->getKey(), 'store_id' => (string) Stores::ensureDefault($this->press)->getKey(), 'qty' => $qty, 'unit_id' => (string) $item->base_unit_id, 'rate' => $rate]], '2026-12-01', userId: $this->pressUserId);
    }

    /** The leaflet of EstimateHelp as a job of 1,000. */
    protected function leafletJob(array $estimate = []): PressJob
    {
        $e = $this->estimate($estimate);

        return Jobs::create($this->press, ['form_key' => $this->key(), 'due_on' => '2026-12-28'] + Jobs::start($this->press, (string) $e->getKey(), 0, null, 1, null), $this->pressUserId);
    }

    protected function plainJob(array $more = []): PressJob
    {
        return Jobs::create($this->press, $more + ['form_key' => $this->key(), 'party_id' => (string) $this->school->getKey(), 'name' => 'ক্যাশ মেমো', 'kind' => 'memo', 'quantity' => 100, 'due_on' => '2026-12-28', 'price_paisa' => 500000], $this->pressUserId);
    }

    /** @return array<string, mixed> */
    protected function usage(array $rows, array $more = []): array
    {
        return $more + ['form_key' => $this->key(), 'day' => '2026-12-23', 'rows' => $rows];
    }

    /** @return array<string, mixed> */
    protected function row(Item $item, string $packs = '', string $qty = '', string $spoilt = '', ?string $words = null): array
    {
        return ['item_id' => (string) $item->getKey(), 'packs' => $packs, 'qty' => $qty, 'spoilt' => $spoilt, 'spoilt_words' => $words];
    }

    /** Debit less credit of an account, of one operation when given. */
    protected function books(string $code, ?string $operation = null, ?string $party = null): int
    {
        return (int) DB::table('ledger_lines as l')->join('accounts as a', 'a.id', '=', 'l.account_id')->where('l.business_id', $this->press->getKey())->where('a.code', $code)->when($operation, fn ($q) => $q->where('l.operation_id', $operation))->when($party, fn ($q) => $q->where('l.party_id', $party))->selectRaw('coalesce(sum(l.debit) - sum(l.credit), 0) as n')->value('n');
    }

    /** Bought from a paper shop, all of it owed. */
    protected function buy(Item $item, string $qty, string $unit, int $amount, string $day = '2026-12-22'): void
    {
        $party = Suppliers::quickAdd($this->press, 'কাগজ ঘর '.$day);
        $unitId = $unit === 'pack' ? (string) $item->pack_unit_id : (string) $item->base_unit_id;
        $factor = $unit === 'pack' ? (string) $item->pack_factor : '1';
        Vouchers::create($this->press, 'purchase', ['voucher_date' => $day, 'party_id' => (string) $party->getKey()], [[
            'line_kind' => 'item', 'item_id' => (string) $item->getKey(), 'stock_location_id' => (string) Stores::ensureDefault($this->press)->getKey(), 'qty' => $qty, 'unit_id' => $unitId, 'factor' => $factor, 'qty_base' => (string) ((float) $qty * (float) $factor), 'amount_paisa' => $amount, 'rate_paisa' => intdiv($amount, max(1, (int) $qty)),
        ]], $this->pressUserId);
    }
}
