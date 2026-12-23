<?php

namespace App\Modules\Depreciation\Tests;

use App\Models\Asset;
use App\Models\Voucher;
use App\Modules\Assets\Support\AssetRegister;
use App\Modules\Assets\Support\AssetRuleException;
use App\Modules\Depreciation\Models\AssetBook;
use App\Modules\Depreciation\Support\Books;
use App\Modules\Depreciation\Support\DepreciationException;
use App\Modules\Depreciation\Support\Runs;
use App\Modules\Instalments\Support\Instalments;
use App\Modules\Purchases\Support\Types\PurchaseType;
use App\Modules\Vouchers\Support\VoucherException;
use App\Modules\Vouchers\Support\Vouchers;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

/** M33.05 The cost of an asset goes into the books once, whichever way, with its rule. Added by hand (batch 25). */
class BooksTest extends TestCase
{
    use DepreciationSetup;
    use RefreshDatabase;

    private const REASON = 'ভুল দাম লেখা হয়েছিল';

    private function refused(string $reason, \Closure $do): void
    {
        try {
            $do();
        } catch (DepreciationException $e) {
            $this->assertSame($reason, $e->reason);
            $this->assertStringNotContainsString('depreciation.errors', $e->userMessage());

            return;
        }

        $this->fail('Not refused: '.$reason);
    }

    private function refusedVoucher(string $key, \Closure $do): void
    {
        try {
            $do();
        } catch (VoucherException $e) {
            $this->assertSame($key, $e->codeKey);
            $this->assertStringNotContainsString('depreciation.errors', $e->getMessage());

            return;
        }

        $this->fail('Not refused: '.$key);
    }

    public function test_bought_before_with_what_it_had_lost_worked_out(): void
    {
        $asset = $this->asset();
        $book = $this->book(['bought_on' => '2024-07-01', 'used_from' => '2024-07-01'], $asset);

        // Two years at 10%: 24,000 taka; cash is not touched.
        $this->assertSame([12000000, -2400000, -9600000, 0], $this->nets('1400', '1490', '3030', '1010'));
        $this->assertSame([12000000, -2400000], [$this->net('1400', $asset), $this->net('1490', $asset)]);
        $this->assertSame(['2026-07-01', 2400000], [$book->term()->effective_on->toDateString(), $book->term()->opening_paisa]);
        $this->assertSame(['asset_cost', '2026-07-01', 12000000, 0], [$book->voucher->voucher_type, $book->voucher->voucher_date->toDateString(), $book->voucher->total_paisa, $book->voucher->duePaisa()]);
        $this->assertStringStartsWith('AC-', $book->voucher->number);
        $this->assertSame(['2024-07-01', 12000000], [$asset->fresh()->purchase_date->toDateString(), $asset->fresh()->purchase_cost_paisa]);
        $this->assertBooksAgree();
    }

    public function test_what_the_accountant_typed_counts_and_not_more_than_the_cost(): void
    {
        $this->book(['bought_on' => '2024-07-01', 'used_from' => '2024-07-01', 'opening_paisa' => 5000000]);
        $this->assertSame([12000000, -5000000, -7000000], $this->nets('1400', '1490', '3030'));
        $this->refused('opening_more', fn () => $this->book(['bought_on' => '2024-07-01', 'used_from' => '2024-07-01', 'residual_paisa' => 1000000, 'opening_paisa' => 11000001], $this->asset('দ্বিতীয়')));
    }

    public function test_bought_now_part_paid(): void
    {
        $seller = $this->party();
        $book = $this->book(['way' => 'now', 'bought_on' => '2027-07-05', 'used_from' => '2027-07-08', 'paid_paisa' => 4000000, 'payment_account_id' => $this->account('1010'), 'party_id' => (string) $seller->id]);

        $this->assertSame([12000000, -4000000, -8000000, 0], $this->nets('1400', '1010', '2010', '3030'));
        $this->assertSame(-8000000, $this->net('2010', party: $seller));
        $this->assertSame(['2027-07-05', 12000000, 4000000, 8000000], [$book->voucher->voucher_date->toDateString(), $book->voucher->total_paisa, $book->voucher->paid_paisa, $book->voucher->duePaisa()]);
        $this->assertSame('2027-07-08', $book->term()->effective_on->toDateString());
        $this->assertBooksAgree();
        $other = $this->asset('পাম্প');
        $this->refused('seller', fn () => $this->book(['way' => 'now', 'bought_on' => '2027-07-05', 'used_from' => '2027-07-05', 'paid_paisa' => 0], $other));
        $this->refused('money_account', fn () => $this->book(['way' => 'now', 'bought_on' => '2027-07-05', 'used_from' => '2027-07-05', 'paid_paisa' => 12000000, 'payment_account_id' => $this->account('1400')], $other));
        $this->refused('now_too_old', fn () => $this->book(['way' => 'now', 'bought_on' => '2025-07-05', 'used_from' => '2025-07-05', 'paid_paisa' => 0, 'party_id' => (string) $seller->id], $other));
        $this->assertSame(1, AssetBook::query()->count());
    }

    public function test_a_cost_that_stood_there_without_a_name(): void
    {
        $this->entry('2026-09-10', [['account' => '1400', 'debit' => 15000000], ['account' => '3030', 'credit' => 15000000]]);
        $asset = $this->asset();
        $this->refused('not_there', fn () => $this->book(['way' => 'untagged', 'cost_paisa' => 15000001], $asset));
        $book = $this->book(['way' => 'untagged'], $asset);

        // The account has the same sum as before; a part of it has a name now.
        $this->assertSame([15000000, 12000000, -15000000], [$this->net('1400'), $this->net('1400', $asset), $this->net('3030')]);
        $this->assertSame('2026-09-10', $book->voucher->voucher_date->toDateString());
        $this->assertBooksAgree();
        // Only 30,000 is left for another.
        $this->refused('not_there', fn () => $this->book(['way' => 'untagged'], $this->asset('পাম্প')));
        $second = $this->book(['way' => 'untagged', 'cost_paisa' => 3000000, 'bought_on' => '2025-07-01', 'used_from' => '2025-07-01'], $this->asset('স্প্রে মেশিন'));
        $this->assertSame([15000000, -300000, -14700000], $this->nets('1400', '1490', '3030'));
        $this->assertSame(['2026-09-10', 3000000], [$second->voucher->voucher_date->toDateString(), $second->voucher->total_paisa]);
        $this->assertBooksAgree();
    }

    public function test_a_cost_the_books_know_by_name_is_not_written_again(): void
    {
        $asset = $this->asset();
        $this->entry('2026-08-01', [['account' => '1400', 'debit' => 9000000, 'asset_id' => (string) $asset->id], ['account' => '1010', 'credit' => 9000000]]);
        // Whatever was typed.
        $book = $this->book(['way' => 'before', 'cost_paisa' => 100, 'bought_on' => '2026-08-01', 'used_from' => '2026-08-01'], $asset);
        $this->assertSame(['tagged', null, 9000000, 9000000], [$book->way, $book->voucher_id, $book->term()->cost_paisa, $this->net('1400')]);
        $this->refused('nothing_there', fn () => $this->book(['way' => 'tagged'], $this->asset('পাম্প')));

        // Older depreciation of it comes out of the opening balance alone.
        $old = $this->asset('ট্রলি');
        $this->entry('2026-08-01', [['account' => '1400', 'debit' => 1000000, 'asset_id' => (string) $old->id], ['account' => '3030', 'credit' => 1000000]]);
        $book = $this->book(['bought_on' => '2025-07-01', 'used_from' => '2025-07-01'], $old);
        $this->assertSame([-100000, 1000000], [$this->net('1490', $old), $this->net('1400', $old)]);
        $this->assertSame([100000, 'asset_cost'], [$book->voucher->total_paisa, $book->voucher->voucher_type]);
        $this->assertBooksAgree();
    }

    public function test_once_for_one_asset_and_a_form_sent_twice(): void
    {
        $asset = $this->asset();
        $data = $this->data();
        $first = Books::open($this->business, $asset, $data, (string) $this->user->id);
        $this->assertTrue($first->is(Books::open($this->business, $asset, $data, (string) $this->user->id)));
        $this->refused('already', fn () => $this->book([], $asset));
        $this->assertSame([12000000, 1], [$this->net('1400'), Voucher::query()->count()]);
        $this->expectException(UniqueConstraintViolationException::class);
        $copy = $first->replicate();
        DB::transaction(fn () => $copy->forceFill(['form_key' => (string) Str::uuid(), 'voucher_id' => null])->save());
    }

    public function test_what_was_bought_as_an_expense_is_refused_with_the_way_out(): void
    {
        $asset = $this->asset();
        $expense = $this->spend($asset, 11800000);

        try {
            $this->book([], $asset);
            $this->fail('Counted twice');
        } catch (DepreciationException $e) {
            $this->assertSame(['was_expense', 'not_price'], [$e->reason, $e->field]);
            $this->assertStringContainsString($expense->number, $e->userMessage());
        }

        // Another cost of about the same size: the person says so.
        $this->book(['not_price' => true], $asset);
        $this->assertSame(12000000, $this->net('1400', $asset));

        // Or the expense goes first. A small repair never stands in the way.
        $pump = $this->asset('পাম্প');
        $wrong = $this->spend($pump, 12000000);
        $this->spend($pump, 500000);
        $this->refused('was_expense', fn () => $this->book([], $pump));
        Vouchers::reverse($wrong, self::REASON, (string) $this->user->id);
        $this->book([], $pump);
        $this->assertBooksAgree();
    }

    public function test_land_animals_what_is_not_the_own_and_wrong_rules(): void
    {
        $land = $this->asset('উত্তরের জমি', 'land', ['area_value' => 10, 'area_unit' => 'decimal']);
        $this->refused('land', fn () => $this->book([], $land));
        $book = $this->book(['method' => 'none', 'rate_bp' => null], $land);
        $this->assertSame([12000000, 0], $this->nets('1410', '1400'));
        $this->assertSame('none', $book->term()->method);
        $this->assertSame([], Runs::waiting($this->business)['periods']);

        $this->refused('animals', fn () => $this->book([], $this->asset('লাল গরু', 'animal_group')));
        $this->refused('not_own', fn () => $this->book([], $this->asset('ভাড়ার পাম্প', 'machine', ['ownership' => 'hired', 'owner_party_id' => (string) $this->party()->id])));
        $asset = $this->asset();
        $this->refused('rate_or_life', fn () => $this->book(['life_months' => 60], $asset));
        $this->refused('rate_or_life', fn () => $this->book(['rate_bp' => null], $asset));
        $this->refused('rate', fn () => $this->book(['method' => 'reducing', 'rate_bp' => null, 'life_months' => 60], $asset));
        $this->refused('residual', fn () => $this->book(['residual_paisa' => 12000000], $asset));
        $this->refused('used_from', fn () => $this->book(['used_from' => '2026-06-30'], $asset));
        $this->refused('used_from', fn () => $this->book(['used_from' => '2027-07-11'], $asset));
        $this->refused('cost', fn () => $this->book(['cost_paisa' => 0], $asset));
        AssetRegister::changeStatus($asset, Asset::ARCHIVED, null);
        $this->refused('not_there_any_more', fn () => $this->book([], $asset->fresh()));
    }

    public function test_closed_books_are_not_touched(): void
    {
        $this->lockUpTo('2026-12-31');
        $this->refused('now_too_old', fn () => $this->book(['way' => 'now', 'bought_on' => '2026-12-31', 'used_from' => '2026-12-31', 'paid_paisa' => 0, 'party_id' => (string) $this->party()->id]));
        $book = $this->book([], $this->asset('ট্রলি'));
        // Half a year is lost by the first open day.
        $this->assertSame(['2027-01-01', 600000, '2027-01-01'], [$book->term()->effective_on->toDateString(), $book->term()->opening_paisa, $book->voucher->voucher_date->toDateString()]);
        $this->assertBooksAgree();
    }

    public function test_out_of_the_books_again_and_in_once_more(): void
    {
        $asset = $this->asset();
        $book = $this->book(['bought_on' => '2024-07-01', 'used_from' => '2024-07-01'], $asset);
        Books::cancel($this->business, $book, self::REASON, (string) $this->user->id);
        $this->assertSame([0, 0, 0], $this->nets('1400', '1490', '3030'));
        $this->assertSame(['cancelled', 'reversed'], [$book->fresh()->state, $book->voucher->fresh()->status]);
        $again = $this->book(['cost_paisa' => 10000000], $asset);
        $this->assertSame(10000000, $this->net('1400', $asset));

        // The same from the general page of vouchers.
        Vouchers::reverse($again->voucher, self::REASON, (string) $this->user->id);
        $this->assertSame(['cancelled', 0], [$again->fresh()->state, $this->net('1400')]);
        $this->assertBooksAgree();
    }

    public function test_a_cost_with_depreciation_on_it_stays(): void
    {
        $book = $this->book();
        $this->postNext();
        $this->refusedVoucher('depreciated_first', fn () => Vouchers::reverse($book->voucher, self::REASON));
        $this->refused('posted_already', fn () => Books::cancel($this->business, $book, self::REASON, null));

        // A purchase in instalments that the module only named.
        $plan = Instalments::create($this->business, ['party_id' => (string) $this->party()->id, 'new_asset' => ['type' => 'machine', 'name' => 'হারভেস্টার'], 'bought_on' => '2026-07-01', 'price_paisa' => 50000000, 'down_paisa' => 0, 'interest_paisa' => 0,
            'first_due_on' => '2026-08-01', 'freq' => 'monthly', 'every' => 1, 'count' => 10, 'remind_before_days' => 3, 'form_key' => (string) Str::uuid()], (string) $this->user->id);
        $asset = Asset::query()->findOrFail($plan->asset_id);
        $big = $this->book(['bought_on' => '2026-07-01'], $asset);
        $this->assertSame(['tagged', 50000000], [$big->way, $big->term()->cost_paisa]);
        $bought = Voucher::query()->where('voucher_type', 'asset_purchase')->sole();
        $run = $this->postNext();
        $this->refusedVoucher('depreciated_first', fn () => Vouchers::reverse($bought, self::REASON));
        Runs::undo($run, self::REASON, null);
        $this->assertBooksAgree();
    }

    public function test_the_register_of_assets_does_not_let_it_go_past_the_books(): void
    {
        $book = $this->book();
        $asset = $book->asset;

        foreach ([Asset::SOLD, Asset::RETIRED] as $status) {
            try {
                AssetRegister::changeStatus($asset, $status, 'বিক্রি');
                $this->fail('Left the register only');
            } catch (AssetRuleException $e) {
                $this->assertStringContainsString('অবচয়', $e->getMessage());
            }
        }

        try {
            AssetRegister::update($asset->fresh(), ['ownership' => 'hired', 'owner_party_id' => (string) $this->party()->id], [], $this->business);
            $this->fail('Not the own any more');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('ownership', $e->errors());
        }

        // Put away it stays in the books, and is depreciated.
        AssetRegister::changeStatus($asset->fresh(), Asset::ARCHIVED, null);
        $this->assertCount(1, Runs::waiting($this->business)['periods']);
    }

    public function test_nothing_is_bought_on_the_account_of_what_was_lost(): void
    {
        $this->book(['bought_on' => '2024-07-01', 'used_from' => '2024-07-01']);
        $this->assertNotContains($this->account('1490'), array_keys(PurchaseType::fixedAssetAccounts((string) $this->business->id)));
        $this->get(route('panel.instalments.create'))->assertOk()->assertDontSee('জমা অবচয়');
        $this->assertNotContains('1490', Books::costAccounts($this->business)->pluck('code')->all());
    }
}
