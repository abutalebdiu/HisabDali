<?php

namespace App\Modules\Depreciation\Tests;

use App\Models\Asset;
use App\Models\Operation;
use App\Modules\Assets\Support\AssetRegister;
use App\Modules\Assets\Support\AssetRuleException;
use App\Modules\Depreciation\Models\AssetDisposal;
use App\Modules\Depreciation\Models\DepreciationLine;
use App\Modules\Depreciation\Support\DepreciationException;
use App\Modules\Depreciation\Support\Disposals;
use App\Modules\Depreciation\Support\Register;
use App\Modules\Depreciation\Support\Runs;
use App\Modules\ProfitLoss\Support\ProfitService;
use App\Modules\Vouchers\Support\VoucherException;
use App\Modules\Vouchers\Support\Vouchers;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

/** M33.05 An asset sold, given up or lost: its last depreciation, its cost out, the gain or loss, and all of it back. Added by hand (batch 25). */
class DisposalTest extends TestCase
{
    use DepreciationSetup;
    use RefreshDatabase;

    private const REASON = 'বিক্রি শেষে হয়নি';

    private const ALL = ['1010', '1100', '1400', '1490', '3030', '4980', '5970', '5975'];

    private function refused(string $reason, \Closure $do): void
    {
        try {
            $do();
            $this->fail('Not refused: '.$reason);
        } catch (DepreciationException $e) {
            $this->assertSame($reason, $e->reason);
            $this->assertStringNotContainsString('depreciation.errors', $e->userMessage());
        }
    }

    public function test_sold_with_a_gain_a_part_still_owed(): void
    {
        $book = $this->book();
        $this->postNext();
        $buyer = $this->party('সোলায়মান');
        $gone = $this->sell($book, ['gone_on' => '2027-07-10', 'price_paisa' => 11000000, 'received_paisa' => 5000000, 'party_id' => (string) $buyer->id]);

        // Ten days of the new year: 333.33. Left 1,07,666.67, sold for 1,10,000.
        $this->assertSame([5000000, 6000000, 0, 0, -12000000, -233333, 1233333, 0], $this->nets(...self::ALL));
        $this->assertSame([6000000, -233333], [$this->net('1100', party: $buyer), $this->net('4980', $book->asset)]);
        // He is among those who owe, like any other customer.
        $this->get(route('panel.dues.index'))->assertOk()->assertSee('সোলায়মান')->assertSee('৳৬০,০০০.০০');
        $this->assertSame([12000000, 1233333, 233333], [$gone->cost_paisa, $gone->depreciation_paisa, $gone->gain_paisa]);
        $this->assertSame(['asset_disposal', 11000000, 5000000, 6000000], [$gone->voucher->voucher_type, $gone->voucher->total_paisa, $gone->voucher->paid_paisa, $gone->voucher->duePaisa()]);
        $this->assertMatchesRegularExpression('/^AD-/', $gone->voucher->number);
        $this->assertSame([Asset::SOLD, '2027-07-10', 'gone'], [$book->asset->fresh()->status, $book->asset->fresh()->status_on->toDateString(), $book->fresh()->state]);
        $this->assertSame(['2027-07-01', '2027-07-10', 33333], [($l = DepreciationLine::query()->whereNotNull('disposal_id')->sole())->from_on->toDateString(), $l->to_on->toDateString(), $l->amount_paisa]);
        $this->assertBooksAgree();
        // In the year it was sold it is still on the list, with nothing left; the year after it is not.
        $row = Register::of($this->business, '2027-07-01', '2027-07-10')['rows'][0];
        $this->assertSame([0, 1200000, 33333, -1233333, 0, 0], [$row['cost'], $row['before'], $row['year'], $row['moved'], $row['lost'], $row['value']]);
        $this->assertSame([], Register::of($this->business, '2028-07-01', '2029-06-30')['rows']);
    }

    public function test_given_up_and_lost_is_a_loss_of_what_was_left(): void
    {
        $this->sell($this->book(['bought_on' => '2027-07-01', 'used_from' => '2027-07-01']), ['kind' => 'given_up', 'reason' => 'ভেঙে গেছে']);
        $this->assertSame([0, 0, 0, 0, -12000000, 0, 33333, 11966667], $this->nets(...self::ALL));
        $asset = Asset::query()->sole();
        $this->assertSame([Asset::RETIRED, 'ভেঙে গেছে'], [$asset->status, $asset->status_reason]);
        // What is sent about a price with it counts for nothing.
        $lost = $this->sell($this->book(['bought_on' => '2027-07-10', 'used_from' => '2027-07-10', 'cost_paisa' => 360000, 'rate_bp' => 10000], $this->asset('সাইকেল')), ['kind' => 'lost', 'price_paisa' => 500, 'received_paisa' => 500, 'reason' => 'চুরি গেছে']);
        $this->assertSame([0, -359000, 0], [$lost->price_paisa, $lost->gain_paisa, $this->net('1010')]);
        $this->assertBooksAgree();
    }

    public function test_a_thing_worn_out_completely_and_land_without_a_rule(): void
    {
        $gone = $this->sell($this->book(['bought_on' => '2010-07-01', 'used_from' => '2010-07-01']), ['price_paisa' => 50000]);
        $this->assertSame([50000, 0, 0, 0, 0, -50000, 0, 0], $this->nets(...self::ALL));
        $this->assertSame(50000, $gone->gain_paisa);
        $land = $this->book(['method' => 'none', 'rate_bp' => null, 'bought_on' => '2010-07-01', 'used_from' => '2010-07-01'], $this->asset('ভিটা', 'land', ['area_value' => 5, 'area_unit' => 'decimal']));
        $this->sell($land, ['price_paisa' => 15000000]);
        $this->assertSame([0, -3050000], $this->nets('1410', '4980'));
        $this->assertBooksAgree();
    }

    public function test_all_of_it_comes_back(): void
    {
        $book = $this->book();
        $run = $this->postNext();
        $before = $this->nets(...self::ALL);
        $gone = $this->sell($book);
        // Nothing behind it can go first.
        foreach ([$run->voucher, $book->voucher] as $voucher) {
            try {
                Vouchers::reverse($voucher, self::REASON);
                $this->fail('Went first');
            } catch (VoucherException $e) {
                $this->assertContains($e->codeKey, ['newer_first', 'gone_first', 'depreciated_first']);
            }
        }
        try {
            AssetRegister::restore($book->asset->fresh());
            $this->fail('Back in the register only');
        } catch (AssetRuleException $e) {
            $this->assertStringContainsString('অবচয়', $e->getMessage());
        }

        Disposals::undo($gone, self::REASON, (string) $this->user->id);
        $this->assertSame($before, $this->nets(...self::ALL));
        $this->assertSame([Asset::ACTIVE, 'active', true], [$book->asset->fresh()->status, $book->fresh()->state, $gone->fresh()->isUndone()]);
        $this->assertSame('2027-06-30', Runs::doneThrough($book->fresh(['terms', 'lines'])));
        // And it can be sold again.
        $this->sell($book->fresh(), ['price_paisa' => 100, 'received_paisa' => 100]);
        $this->assertSame([0, 0, 2], [$this->net('1400'), $this->net('1490'), AssetDisposal::query()->count()]);
        $this->assertBooksAgree();
    }

    public function test_a_form_sent_twice_sells_once(): void
    {
        $book = $this->book(['bought_on' => '2027-07-01', 'used_from' => '2027-07-01']);
        $key = (string) Str::uuid();
        $this->assertTrue($this->sell($book, ['form_key' => $key])->is($this->sell($book, ['form_key' => $key])));
        $this->refused('not_active', fn () => $this->sell($book));
        $this->assertSame(10000000, $this->net('1010'));
    }

    public function test_what_stands_in_the_way(): void
    {
        $book = $this->book();
        $this->refused('post_first', fn () => $this->sell($book));
        // Bought long ago, in the books since July 2026.
        $old = $this->book(['bought_on' => '2020-01-01', 'used_from' => '2020-01-01', 'opening_paisa' => 12000000], $this->asset('পুরোনো ট্রলি'));
        $this->refused('gone_before_cost', fn () => $this->sell($old, ['gone_on' => '2026-06-30']));
        $this->sell($old, ['price_paisa' => 1, 'received_paisa' => 1]);
        $this->postNext();
        $this->refused('gone_before', fn () => $this->sell($book, ['gone_on' => '2027-06-29']));
        $this->refused('gone_on', fn () => $this->sell($book, ['gone_on' => '2027-07-11']));
        $this->refused('buyer', fn () => $this->sell($book, ['received_paisa' => 1]));
        $this->refused('received_more', fn () => $this->sell($book, ['received_paisa' => 10000001]));
        $this->refused('price', fn () => $this->sell($book, ['price_paisa' => 0]));
        $this->refused('money_account', fn () => $this->sell($book, ['payment_account_id' => null]));
        $this->entry('2027-07-02', [['account' => '1400', 'debit' => 100, 'asset_id' => (string) $book->asset_id], ['account' => '1010', 'credit' => 100]]);
        $this->refused('cost_changed', fn () => $this->sell($book));
        $this->entry('2027-07-02', [['account' => '1400', 'credit' => 100, 'asset_id' => (string) $book->asset_id], ['account' => '1010', 'debit' => 100]]);
        $this->lockUpTo('2027-07-05');
        $this->refused('locked', fn () => $this->sell($book, ['gone_on' => '2027-07-05']));

        // In use somewhere: the register refuses, and nothing of it stays in the books.
        (new Operation)->forceFill(['business_id' => $this->business->id, 'operation_type' => 'crop_cycle', 'code' => 'CC-1', 'title' => 'আমন', 'status' => 'active', 'starts_on' => '2027-07-01', 'asset_id' => $book->asset_id])->save();
        try {
            $this->sell($book);
            $this->fail('Sold while in use');
        } catch (AssetRuleException) {
            $this->assertSame([12000000, 1, 'active', 1], [$this->net('1400'), $this->net('1010'), $book->fresh()->state, AssetDisposal::query()->count()]);
        }
    }

    public function test_the_profit_of_the_business_and_of_the_asset(): void
    {
        $book = $this->book();
        $this->spend($book->asset, 100000);
        $this->postNext();
        $this->sell($book, ['price_paisa' => 5000000]);
        $id = (string) $this->business->id;
        // 12,000 a year, 333.33 for ten days, 57,666.67 less than what was left.
        $this->assertSame(['income' => 0, 'expense' => 7100000, 'profit' => -7100000], ProfitService::totals($id, '2026-07-01', '2027-07-10'));
        $this->assertSame(['depreciation' => 1233333, 'loss' => 5766667, 'gain' => 0, 'sale' => 5766667], ProfitService::wear($id, '2026-07-01', '2027-07-10', ['asset' => $book->asset]));
        $this->assertSame(0, array_sum($this->nets(...self::ALL, ...['5290'])));
    }
}
