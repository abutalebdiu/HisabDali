<?php

namespace App\Modules\Vouchers\Tests;

use App\Models\Business;
use App\Models\User;
use App\Modules\Loans\Support\LoanCodes;
use App\Modules\Lots\Support\LotNumbers;
use App\Modules\Operations\Support\OperationCodes;
use App\Modules\Quotations\Support\DocSeries;
use App\Modules\Quotations\Support\QuotationSettings;
use App\Modules\SmsPurchases\Support\SmsOrders;
use App\Modules\Stock\Support\Numbers;
use App\Modules\Vouchers\Support\VoucherNumbers;
use App\Modules\Vouchers\Support\VoucherSettings;
use App\Support\Numbering\Highest;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * The numbers of papers (batch 27): the next one is read from an index and
 * not from all numbers of the year, no number twice, and no two kinds of
 * paper of one business that begin with the same letters.
 */
class NumberSeriesTest extends TestCase
{
    use RefreshDatabase;

    private const DAY = '2026-12-23';

    private function paper(string $businessId, string $number, string $connection = ''): void
    {
        DB::connection($connection ?: null)->table('vouchers')->insert(['id' => (string) Str::uuid(), 'business_id' => $businessId, 'voucher_type' => 'sale', 'number' => $number, 'voucher_date' => self::DAY, 'total_paisa' => 0]);
    }

    /** @return array{sql: string, bindings: array<mixed>} the one reading of the table while $make runs */
    private function reading(string $table, callable $make): array
    {
        $seen = [];
        $on = true;
        DB::listen(function (QueryExecuted $q) use (&$seen, &$on, $table) {
            if ($on && str_contains($q->sql, '"'.$table.'"')) {
                $seen[] = ['sql' => $q->sql, 'bindings' => $q->bindings];
            }
        });
        $make();
        $on = false;
        $this->assertCount(1, $seen, 'One query, whatever is there.');

        return $seen[0];
    }

    /** Rows of the table that the database looks at for this query. */
    private function rowsRead(array $query): int
    {
        $plan = json_decode(DB::selectOne('explain (analyze, format json) '.$query['sql'], $query['bindings'])->{'QUERY PLAN'}, true);
        $count = function (array $node) use (&$count): int {
            $own = isset($node['Relation Name']) ? (int) round(($node['Actual Rows'] + ($node['Rows Removed by Filter'] ?? 0) + ($node['Rows Removed by Index Recheck'] ?? 0)) * $node['Actual Loops']) : 0;

            return $own + array_sum(array_map($count, $node['Plans'] ?? []));
        };

        return $count($plan[0]['Plan']);
    }

    public function test_the_next_number_of_a_year_with_five_thousand_papers_reads_a_few_rows_only(): void
    {
        $id = (string) $this->signInOwner()['business']->id;
        $other = (string) $this->signInOwner()['business']->id;
        foreach ([[$id, 'SL', 5000], [$id, 'CL', 700], [$other, 'SL', 900]] as [$business, $prefix, $many]) {
            DB::statement("insert into vouchers (id, business_id, voucher_type, number, voucher_date, total_paisa)
                select gen_random_uuid(), ?::uuid, 'sale', ? || lpad(n::text, 4, '0'), '2026-12-23', 0 from generate_series(1, ?::int) n", [$business, $prefix.'-26-SRV0-', $many]);
        }
        DB::statement("insert into operations (id, business_id, operation_type, code, title, status, starts_on)
            select gen_random_uuid(), ?::uuid, 'trip', 'TP-26-SRV0-' || lpad(n::text, 4, '0'), 'x', 'planned', '2026-12-23' from generate_series(1, 5000) n", [$id]);
        DB::statement('analyze vouchers');
        DB::statement('analyze operations');

        $made = '';
        $query = $this->reading('vouchers', function () use (&$made, $id) {
            $made = VoucherNumbers::next($id, 'SL', self::DAY);
        });
        $this->assertSame('SL-26-SRV0-5001', $made);
        $this->assertLessThanOrEqual(12, $this->rowsRead($query));

        $query = $this->reading('operations', function () use (&$made, $id) {
            $made = OperationCodes::next($id, 'trip', self::DAY);
        });
        $this->assertSame('TP-26-SRV0-5001', $made);
        $this->assertLessThanOrEqual(12, $this->rowsRead($query));
        $this->assertSame('SL-26-SRV0-0901', VoucherNumbers::next($other, 'SL', self::DAY));
    }

    public function test_the_greatest_number_counts_not_the_last_word_in_the_alphabet(): void
    {
        $id = (string) $this->signInOwner()['business']->id;
        $this->assertSame('SL-26-SRV0-0001', VoucherNumbers::next($id, 'SL', self::DAY));

        foreach (['SL-26-SRV0-0007', 'SL-26-SRV0-9999', 'SL-25-SRV0-0300', 'SL-26-A1B2-0044', 'SL-26-SRV0-12X45', 'SR-26-SRV0-0900'] as $number) {
            $this->paper($id, $number);
        }
        $this->assertSame('SL-26-SRV0-10000', VoucherNumbers::next($id, 'SL', self::DAY));
        $this->paper($id, 'SL-26-SRV0-10000');
        $this->assertSame('SL-26-SRV0-10001', VoucherNumbers::next($id, 'SL', self::DAY));
        // A phone, another year and another business have their own row of numbers.
        $this->assertSame('SL-26-A1B2-0045', VoucherNumbers::next($id, 'SL', self::DAY, 'A1B2'));
        $this->assertSame('SL-25-SRV0-0301', VoucherNumbers::next($id, 'SL', '2026-06-30'));
        $this->assertSame('SL-26-SRV0-0001', VoucherNumbers::next((string) $this->signInOwner()['business']->id, 'SL', self::DAY));
    }

    /** Two real connections: the second waits until the first has saved its paper. */
    public function test_two_at_once_never_get_the_same_number(): void
    {
        $was = DB::getDefaultConnection();
        foreach (['one', 'two'] as $name) {
            config(['database.connections.'.$name => config('database.connections.'.$was)]);
        }
        [$user, $id] = [(string) Str::uuid(), (string) Str::uuid()];
        [$one, $two] = [DB::connection('one'), DB::connection('two')];
        $one->table('users')->insert(['id' => $user, 'name' => 'দুইজন', 'password' => 'x']);

        try {
            $one->table('businesses')->insert(['id' => $id, 'owner_id' => $user, 'name' => 'এক সাথে', 'type' => 'retail', 'district' => 'dhaka', 'upazila' => 'সাভার']);
            $two->statement("set lock_timeout = '150ms'");
            $next = function (string $on) use ($id, $was): string {
                DB::setDefaultConnection($on);
                try {
                    return VoucherNumbers::next($id, 'SL', self::DAY);
                } finally {
                    DB::setDefaultConnection($was);
                }
            };

            $one->beginTransaction();
            $first = $next('one');
            $this->paper($id, $first, 'one');
            try {
                $next('two');
                $this->fail('The second did not wait for the first.');
            } catch (QueryException $e) {
                $this->assertSame('55P03', $e->getCode());
            }
            $one->commit();
            $this->assertSame(['SL-26-SRV0-0001', 'SL-26-SRV0-0002'], [$first, $next('two')]);
        } finally {
            while ($one->transactionLevel() > 0) {
                $one->rollBack();
            }
            $one->table('vouchers')->where('business_id', $id)->delete();
            $one->table('businesses')->where('id', $id)->delete();
            $one->table('users')->where('id', $user)->delete();
            DB::purge('one');
            DB::purge('two');
        }
    }

    public function test_a_series_with_new_letters_goes_on_after_its_old_numbers(): void
    {
        ['business' => $business] = $this->signInOwner();
        $id = (string) $business->id;
        $this->paper($id, 'DN-26-SRV0-0004');
        $this->assertSame('DE-26-SRV0-0005', VoucherNumbers::next($id, VoucherSettings::prefix('depreciation'), self::DAY));
        // An app that is not renewed yet may still send the old letters; letters of another kind are refused.
        $this->assertTrue(VoucherNumbers::valid('DN-26-A1B2-0001', 'DE', self::DAY));
        $this->assertTrue(VoucherNumbers::valid('DE-26-A1B2-0001', 'DE', self::DAY));
        $this->assertFalse(VoucherNumbers::valid('SL-26-A1B2-0001', 'DE', self::DAY));
        $this->assertFalse(VoucherNumbers::valid('DE-26-A1B2-0001', 'DN', self::DAY));

        // A loan taken as dadan keeps DN.
        $this->assertSame('DN-26-SRV0-0001', LoanCodes::next($id, 'dadan_taken', self::DAY));

        DB::table('quotations')->insert(['id' => (string) Str::uuid(), 'business_id' => $id, 'prospect_name' => 'করিম', 'number' => 'QT-26-SRV0-0002', 'order_number' => 'SO-26-SRV0-0002', 'quote_date' => self::DAY, 'valid_until' => self::DAY]);
        $this->assertSame('OR-26-SRV0-0003', DocSeries::next($id, 'quotations', 'order_number', QuotationSettings::prefix('order'), self::DAY));
        $this->assertSame('QT-26-SRV0-0003', DocSeries::next($id, 'quotations', 'number', QuotationSettings::prefix('quotation'), self::DAY));

        $this->assertSame('SA-26-SRV0-0001', Numbers::next($id, 'stock_entries', 'adjustment', self::DAY));
        $this->assertSame('LA-26-SRV0-0001', LotNumbers::next($id, 'lot_splits', (string) config('hisabdali.lots.split_prefix'), self::DAY));
        $this->assertMatchesRegularExpression('/^SK-\d{2}-00001$/', SmsOrders::nextNumber());
        $this->assertSame(0, Highest::of('sms_orders', 'number', 'SK', '-26-'));
    }

    /** The papers one business writes or gets: every kind begins with letters of its own. */
    public function test_no_two_kinds_of_paper_of_a_business_begin_alike(): void
    {
        $c = fn (string $key) => (array) config('hisabdali.'.$key);
        $all = collect([
            // Owner money has OC and OD; its own OM is only the fallback.
            $c('vouchers.prefixes'), $c('vouchers.owner_money_prefixes'), $c('operations.prefixes'), $c('quotations.prefixes'), $c('assets.code_prefixes'),
            collect($c('loans.kinds'))->pluck('prefix')->all(), [config('hisabdali.challans.prefix'), config('hisabdali.lots.prefix'), config('hisabdali.lots.split_prefix')],
            [config('hisabdali.sellers.number_prefix'), config('hisabdali.sms_purchases.number_prefix'), config('hisabdali.ai_credits.number_prefix'), config('hisabdali.seller_orders.number_prefix')],
            [config('hisabdali.stock.prefixes.adjustment'), config('hisabdali.stock.prefixes.harvest')],
        ])->flatMap(fn (array $list) => array_values($list));

        $this->assertSame([], $all->duplicates()->values()->all());
    }
}
