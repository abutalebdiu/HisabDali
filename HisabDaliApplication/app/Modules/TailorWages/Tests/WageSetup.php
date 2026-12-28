<?php

namespace App\Modules\TailorWages\Tests;

use App\Models\BusinessModule;
use App\Modules\Ledger\Support\Posting;
use App\Modules\Parties\Models\Party;
use App\Modules\TailorMeasures\Models\TailorGarment;
use App\Modules\TailorOrders\Models\TailorOrder;
use App\Modules\TailorOrders\Models\TailorPiece;
use App\Modules\TailorOrders\Tests\TailorSetup;
use App\Modules\TailorWages\Models\TailorWagePayment;
use App\Modules\TailorWages\Models\TailorWageRate;
use App\Modules\TailorWages\Support\Pays;
use App\Modules\TailorWages\Support\Rates;
use App\Modules\TailorWages\Support\Reckon;
use App\Modules\TailorWages\Support\WageException;
use App\Modules\TailorWages\Support\WagePeople;
use App\Modules\Vouchers\Support\VoucherException;
use Closure;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/** M62.04 The shop of TailorOrders\Tests\TailorSetup with ৳50,000 in cash and two tailors, করিম and রহিম; a panjabi earns ৳120, a pyjama ৳60. Names invented. Added by hand (batch 38). */
trait WageSetup
{
    use TailorSetup;

    protected Party $karim;

    protected Party $rahim;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpTailor();
        $this->hr(true); // wages of tailors need HR (batch 39)
        Posting::post($this->shop, '2026-10-01', ['1010' => 50000_00, '3010' => -50000_00], ['type' => 'test', 'id' => (string) Str::uuid()], memo: 'start');
        $this->karim = WagePeople::add($this->shop, ['name' => 'করিম দর্জি']);
        $this->rahim = WagePeople::add($this->shop, ['name' => 'রহিম দর্জি']);
        $this->rate($this->panjabi, 120);
        $this->rate($this->pyjama, 60);
    }

    protected function hr(bool $on): void
    {
        BusinessModule::query()->withoutGlobalScopes()->updateOrCreate(['business_id' => $this->shop->getKey(), 'module' => 'M79'], ['enabled' => $on]);
        $this->shop = $this->shop->fresh();
    }

    protected function rate(TailorGarment $garment, int $taka, array $more = []): TailorWageRate
    {
        return Rates::save($this->shop, null, $more + ['garment_id' => (string) $garment->getKey(), 'part' => 'whole', 'party_id' => null, 'urgent' => false, 'rate_paisa' => $taka * 100, 'starts_on' => '2026-01-01', 'note' => null], $this->by);
    }

    /** An order that is sewn; without $lines two panjabis and a pyjama. */
    protected function sewn(?Party $by, ?array $lines = null, array $more = []): TailorOrder
    {
        $order = $this->order($lines, $more);
        $by === null || $order->pieces()->update(['worker_party_id' => $by->getKey(), 'worker_name' => $by->name]);

        return $this->steps($order);
    }

    protected function piece(TailorOrder $order, int $no): TailorPiece
    {
        return $order->pieces()->where('no', $no)->firstOrFail();
    }

    /** Reckons these as the page would show them. @param list<Party> $people @param array<string, mixed> $hand add, add_words, less, less_words of the first @return Collection<int, \App\Modules\TailorWages\Models\TailorWageRun> */
    protected function reckon(array $people, array $hand = [], ?string $to = null, ?string $key = null): Collection
    {
        $plan = Reckon::plan($this->shop, $to ??= now('Asia/Dhaka')->toDateString())['people'];
        $rows = [];

        foreach ($people as $i => $p) {
            $rows[(string) $p->getKey()] = ($i === 0 ? $hand : []) + ['seen' => $plan[(string) $p->getKey()]['sum'] ?? 0, 'add' => 0, 'add_words' => null, 'less' => 0, 'less_words' => null];
        }

        return Reckon::save($this->shop, $to, $rows, $key ?? (string) Str::uuid(), $this->by);
    }

    protected function pay(Party $party, int $taka, bool $ahead = false, ?string $key = null): TailorWagePayment
    {
        return Pays::pay($this->shop, [(string) $party->getKey() => $taka * 100], ['account_id' => $this->cash, 'day' => now('Asia/Dhaka')->toDateString(), 'key' => $key ?? (string) Str::uuid(), 'ahead' => $ahead], $this->by)->first();
    }

    protected function refuses(string $reason, Closure $do): void
    {
        try {
            $do();
        } catch (WageException|VoucherException $e) {
            $this->assertSame($reason, $e instanceof WageException ? $e->reason : $e->codeKey);

            return;
        }

        $this->fail('Nothing was refused: '.$reason);
    }
}
