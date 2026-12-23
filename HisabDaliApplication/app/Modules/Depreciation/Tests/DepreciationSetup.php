<?php

namespace App\Modules\Depreciation\Tests;

use App\Models\Account;
use App\Models\Asset;
use App\Models\Business;
use App\Models\User;
use App\Models\Voucher;
use App\Modules\Assets\Support\AssetRegister;
use App\Modules\Depreciation\Models\AssetBook;
use App\Modules\Depreciation\Models\AssetDisposal;
use App\Modules\Depreciation\Models\DepreciationRun;
use App\Modules\Depreciation\Support\Books;
use App\Modules\Depreciation\Support\DepreciationSettings;
use App\Modules\Depreciation\Support\Disposals;
use App\Modules\Depreciation\Support\Register;
use App\Modules\Depreciation\Support\Runs;
use App\Modules\IncomeExpense\Support\CategoryVouchers;
use App\Modules\Ledger\Support\BusinessBooks;
use App\Modules\Ledger\Support\LedgerReport;
use App\Modules\Ledger\Support\Posting;
use App\Modules\Parties\Models\Party;
use App\Support\Access\CurrentBusiness;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

/** M33.05 A farm with books, on 10 July 2027: the year 2026-27 is over. Added by hand (batch 25). */
trait DepreciationSetup
{
    protected User $user;

    protected Business $business;

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
        $this->withoutVite();
        $this->clockAt('2027-07-10 12:00');
        ['user' => $this->user, 'business' => $this->business] = $this->signInOwner('farm');
        BusinessBooks::setUp($this->business);
        $this->begin();
    }

    /** Depreciation is written from this year on. @param array<string, mixed> $more */
    protected function begin(string $start = '2026-07-01', array $more = []): void
    {
        DepreciationSettings::save($this->business, $more + ['start_on' => $start]);
    }

    protected function clockAt(string $dhaka): void
    {
        Carbon::setTestNow(Carbon::parse($dhaka, 'Asia/Dhaka')->utc());
    }

    protected function asMember(User $user, Business $business): void
    {
        $this->actingAs($user)->withSession([CurrentBusiness::SESSION_KEY => $business->getKey()]);
        $this->freshAccess();
        $this->openBusinessAs($user, $business);
    }

    protected function asset(string $name = 'পাওয়ার টিলার', string $type = 'machine', array $data = []): Asset
    {
        return AssetRegister::create($type, $data + ['name' => $name, 'ownership' => 'own'], [], $this->business->fresh());
    }

    /** ৳1,20,000, bought before HisabDali, 10% a year in equal parts. @param array<string, mixed> $data */
    protected function data(array $data = []): array
    {
        return $data + ['form_key' => (string) Str::uuid(), 'way' => AssetBook::BEFORE, 'cost_paisa' => 12000000, 'bought_on' => '2026-07-01', 'used_from' => '2026-07-01', 'method' => 'straight', 'rate_bp' => 1000, 'residual_paisa' => 0];
    }

    /** @param array<string, mixed> $data */
    protected function book(array $data = [], ?Asset $asset = null): AssetBook
    {
        return Books::open($this->business, $asset ?? $this->asset(), $this->data($data), (string) $this->user->id)->fresh(['asset', 'terms']);
    }

    /** Writes the oldest period that waits. */
    protected function postNext(?string $endsOn = null): DepreciationRun
    {
        $period = Runs::waiting($this->business->fresh())['periods'][0];

        return Runs::post($this->business->fresh(), $endsOn ?? $period['ends_on'], $period['total'], (string) Str::uuid(), (string) $this->user->id);
    }

    /** @param array<string, mixed> $data */
    protected function sell(AssetBook $book, array $data = []): AssetDisposal
    {
        return Disposals::write($this->business->fresh(), $book, $data + ['kind' => 'sold', 'gone_on' => '2027-07-10', 'price_paisa' => 10000000, 'received_paisa' => $data['price_paisa'] ?? 10000000, 'payment_account_id' => $this->account('1010'), 'form_key' => (string) Str::uuid()], (string) $this->user->id);
    }

    protected function account(string $code): string
    {
        return (string) Account::withoutGlobalScope('business')->where('business_id', $this->business->id)->where('code', $code)->value('id');
    }

    /** Debit less credit in paisa. */
    protected function net(string $code, ?Asset $asset = null, ?Party $party = null): int
    {
        return (int) DB::table('ledger_lines as l')->join('accounts as a', 'a.id', '=', 'l.account_id')->where('l.business_id', $this->business->id)->where('a.code', $code)
            ->when($asset, fn ($q) => $q->where('l.asset_id', $asset->id))->when($party, fn ($q) => $q->where('l.party_id', $party->id))->selectRaw('coalesce(sum(debit), 0) - coalesce(sum(credit), 0) as n')->value('n');
    }

    /** @return list<int> */
    protected function nets(string ...$codes): array
    {
        return array_map(fn (string $c) => $this->net($c), $codes);
    }

    protected function party(string $name = 'মালেক ট্রেডার্স'): Party
    {
        $party = new Party(['name' => $name]);
        $party->forceFill(['business_id' => $this->business->id])->save();

        return $party;
    }

    protected function lockUpTo(?string $day): void
    {
        Business::query()->whereKey($this->business->id)->update(['lock_date' => $day]);
        $this->business->refresh();
    }

    protected function spend(Asset $asset, int $paisa, string $day = '2026-08-01', string $code = '5290'): Voucher
    {
        return CategoryVouchers::record($this->business, 'expense', ['voucher_date' => $day, 'asset_id' => (string) $asset->id, 'notes' => '', 'lines' => [['account_id' => $this->account($code), 'amount_paisa' => $paisa]],
            'payments' => [['account_id' => $this->account('1010'), 'amount_paisa' => $paisa]]], (string) $this->user->id);
    }

    /** Something straight in the ledger. @param list<array<string, mixed>> $lines */
    protected function entry(string $day, array $lines): void
    {
        Posting::post($this->business, $day, $lines, ['type' => 'test', 'id' => (string) Str::uuid()]);
    }

    /** The books are balanced, and the register is what the trial balance says, account by account. */
    protected function assertBooksAgree(string $from = '2026-07-01', string $to = '2027-07-10'): array
    {
        $this->assertTrue(LedgerReport::trialBalance($this->business, $to)['balanced']);
        $sums = Register::of($this->business, $from, $to)['totals'];
        $rows = collect(LedgerReport::trialBalance($this->business, $to)['rows'])->mapWithKeys(fn (array $r) => [$r['account']->code => $r['debit'] - $r['credit']]);
        $fixed = Account::withoutGlobalScope('business')->where('business_id', $this->business->id)->where('subtype', 'fixed_asset')->whereNotIn('code', ['1490', '1420'])->pluck('code');
        $this->assertSame((int) $rows->only($fixed->all())->sum(), $sums['cost']);
        $this->assertSame(-(int) $rows->get('1490', 0), $sums['lost']);
        $this->assertSame($sums['cost'] - $sums['lost'], $sums['value']);
        $this->assertSame($sums['lost'], $sums['before'] + $sums['year'] + $sums['moved']);

        return $sums;
    }
}
