<?php

namespace App\Modules\BakerWages\Tests;

use App\Models\BusinessModule;
use App\Modules\BakeGoods\Tests\BakeSetup;
use App\Modules\BakerWages\Models\BakerWagePayment;
use App\Modules\BakerWages\Models\BakerWageRate;
use App\Modules\BakerWages\Support\Makers;
use App\Modules\BakerWages\Support\Pays;
use App\Modules\BakerWages\Support\Rates;
use App\Modules\BakerWages\Support\Reckon;
use App\Modules\BakerWages\Support\WageBook;
use App\Modules\BakerWages\Support\WageException;
use App\Modules\Ledger\Support\Posting;
use App\Modules\Parties\Models\Party;
use App\Modules\Sales\Support\SalesBook;
use App\Modules\Vouchers\Support\VoucherException;
use Closure;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/** M67.05 The sweet shop of BakeSetup with HR, two makers (Karim, Rahim), ৳50,000 in cash and recipes of flour and milk. Names invented. Added by hand (batch 40). */
trait MakerSetup
{
    use BakeSetup {
        setUp as private setUpBakery;
    }

    protected Party $karim;

    protected Party $rahim;

    protected string $by;

    protected string $cash;

    protected function setUp(): void
    {
        $this->setUpBakery();
        $this->hr(true);
        $this->by = (string) $this->user->id;
        $this->cash = (string) SalesBook::cashAccountId($this->business);
        Posting::post($this->business, '2027-01-01', ['1010' => 50000_00, '3010' => -50000_00], ['type' => 'test', 'id' => (string) Str::uuid()], memo: 'start');
        $this->stock('flour', 500, 25000);
        $this->stock('milk', 500, 40000);
        $this->recipe('rasgulla', '100', ['flour' => ['1', 'kg'], 'milk' => ['10', 'litre']]);
        $this->recipe('sandesh', '10', ['milk' => ['20', 'litre']]);
        $this->karim = Makers::add($this->business, ['name' => 'Karim']);
        $this->rahim = Makers::add($this->business, ['name' => 'Rahim']);
    }

    protected function hr(bool $on): void
    {
        BusinessModule::query()->withoutGlobalScopes()->updateOrCreate(['business_id' => $this->business->id, 'module' => 'M79'], ['enabled' => $on]);
        $this->business = $this->business->fresh();
        $this->freshAccess();
    }

    /** ৳ for every $per pieces or kilos of a good; without a good for all. @param array<string, mixed> $more */
    protected function rate(?string $good, int $taka, string $basis = 'qty', ?string $per = null, array $more = []): BakerWageRate
    {
        return Rates::save($this->business, null, $more + ['item_id' => $good === null ? null : $this->goods[$good], 'party_id' => null, 'basis' => $basis, 'per_qty' => $per, 'rate_paisa' => $taka * 100, 'starts_on' => '2027-01-01', 'note' => null], $this->by);
    }

    /** @param list<Party> $people @param array<string, mixed> $hand add, add_words, less, less_words of the first @return Collection<int, \App\Modules\BakerWages\Models\BakerWageRun> */
    protected function reckon(array $people, array $hand = [], string $to = '2027-01-14', ?string $key = null): Collection
    {
        $plan = Reckon::plan($this->business, $to)['people'];
        $rows = [];

        foreach ($people as $i => $p) {
            $rows[(string) $p->getKey()] = ($i === 0 ? $hand : []) + ['seen' => $plan[(string) $p->getKey()]['sum'] ?? 0, 'add' => 0, 'add_words' => null, 'less' => 0, 'less_words' => null];
        }

        return Reckon::save($this->business, $to, $rows, $key ?? (string) Str::uuid(), $this->by);
    }

    protected function pay(Party $party, int $taka, bool $ahead = false, ?string $key = null): BakerWagePayment
    {
        return Pays::pay($this->business, [(string) $party->getKey() => $taka * 100], ['account_id' => $this->cash, 'day' => '2027-01-14', 'key' => $key ?? (string) Str::uuid(), 'ahead' => $ahead], $this->by)->first();
    }

    protected function owedTo(Party $party): int
    {
        return WageBook::owedTo((string) $this->business->getKey(), (string) $party->getKey());
    }

    protected function refuses(string $reason, Closure $do): void
    {
        try {
            $do();
        } catch (WageException $e) {
            $this->assertStringNotContainsString('.errors.', $e->userMessage());
            $this->assertSame($reason, $e->reason);

            return;
        } catch (VoucherException $e) {
            $this->assertSame($reason, $e->codeKey);

            return;
        }

        $this->fail('Nothing was refused: '.$reason);
    }
}
