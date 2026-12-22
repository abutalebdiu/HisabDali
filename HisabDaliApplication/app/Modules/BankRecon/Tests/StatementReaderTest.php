<?php

namespace App\Modules\BankRecon\Tests;

use App\Modules\BankRecon\Support\Matcher;
use App\Modules\BankRecon\Support\StatementReader;
use Tests\TestCase;

/** M13.16 Reading a bank's file and proposing matches, without the database. Added by hand (batch 15). */
class StatementReaderTest extends TestCase
{
    public function test_dates_of_many_banks_are_read_day_first(): void
    {
        foreach (['05/12/2026', '5-12-26', '05.12.2026 10:22', '05-Dec-2026', '5 Dec 26', 'Dec 05, 2026', '2026-12-05', '2026-12-05 09:10:11', '০৫/১২/২০২৬', '46361'] as $text) {
            $this->assertSame('2026-12-05', StatementReader::date($text), $text);
        }

        foreach (['', 'Date', '31/02/2026', '12/31/2026', '5 Foo 2026', '1,250.50'] as $text) {
            $this->assertNull(StatementReader::date($text), $text);
        }
    }

    public function test_amounts_become_whole_paisa(): void
    {
        foreach (['1,250.50' => 125050, '১,২৫০.৫০' => 125050, '৳ 300' => 30000, '(300)' => -30000, '-300.1' => -30010, '300 Dr' => -30000, '300 Cr.' => 30000, '1250.505' => 125051, 'BDT 1,00,000.00' => 10000000] as $text => $paisa) {
            $this->assertSame($paisa, StatementReader::money((string) $text), (string) $text);
        }

        $this->assertNull(StatementReader::money('abc'));
        $this->assertNull(StatementReader::money('12.5.6'));
    }

    public function test_the_heading_row_is_found_under_the_banks_address(): void
    {
        $rows = [
            1 => ['Sonali Bank PLC', '', ''], 2 => ['Account: 0012345678', '', ''],
            4 => ['Txn Date', 'Particulars', 'Cheque No', 'Withdrawal', 'Deposit', 'Balance'],
            5 => ['01/12/2026', 'Opening Balance', '', '', '', '5,000.00'],
            6 => ['02/12/2026', 'CASH DEPOSIT', '', '', '2,000.00', '7,000.00'],
            7 => ['', 'SAVAR BRANCH', '', '', '', ''],
            8 => ['03/12/2026', 'CHQ PAID', '0012345', '1,500.00', '', '5,500.00'],
            9 => ['31/12/2026', 'NEXT', '', '10.00', '', '5,490.00'],
            10 => ['03/12/2026', 'NOT READABLE', '', 'x10', '', '5,490.00'],
            11 => ['', 'Total', '', '1,500.00', '2,000.00', ''],
        ];
        $guess = StatementReader::guess($rows);

        $this->assertSame(4, $guess['row']);
        $this->assertSame(['date' => 0, 'details' => 1, 'ref' => 2, 'out' => 3, 'in' => 4, 'balance' => 5], $guess['map']);

        $read = StatementReader::lines($rows, 4, $guess['map'], '2026-12-01', '2026-12-30');
        $this->assertSame([200000, -150000], array_column($read['lines'], 'amount'));
        $this->assertSame('CASH DEPOSIT SAVAR BRANCH', $read['lines'][0]['details']);
        $this->assertSame('0012345', $read['lines'][1]['ref']);
        $this->assertSame([700000, 550000], array_column($read['lines'], 'balance'));
        $this->assertSame([[9, 'period'], [10, 'amount']], array_map(fn ($l) => [$l['row'], $l['why']], $read['left']));
    }

    public function test_one_money_column_with_a_side_and_bangla_headings(): void
    {
        $rows = [1 => ['Date', 'Details', 'Amount', 'Dr/Cr'], 2 => ['02/12/2026', 'A', '100', 'DR'], 3 => ['02/12/2026', 'B', '250', 'CR'], 4 => ['02/12/2026', 'C', '5', '?']];
        $guess = StatementReader::guess($rows);
        $read = StatementReader::lines($rows, $guess['row'], $guess['map'], '2026-12-01', '2026-12-31');
        $this->assertSame([-10000, 25000], array_column($read['lines'], 'amount'));
        $this->assertSame('amount', $read['left'][0]['why']);

        $this->assertSame(['date' => 0, 'details' => 1, 'in' => 2, 'out' => 3, 'balance' => 4], StatementReader::mapOf(['তারিখ', 'বিবরণ', 'জমা', 'উত্তোলন', 'স্থিতি']));
    }

    /** @return array{id: string, date: string, amount: int, text: string} */
    private function row(string $id, string $date, int $amount, string $text = ''): array
    {
        return ['id' => $id, 'date' => $date, 'amount' => $amount, 'text' => $text];
    }

    public function test_the_same_number_goes_before_the_nearer_day(): void
    {
        $out = Matcher::suggest(
            [$this->row('b1', '2026-12-10', -5000, 'CHQ 0012345'), $this->row('b2', '2026-12-10', -5000, 'cash')],
            [$this->row('e1', '2026-11-20', -5000, 'চেক ১২৩৪৫'), $this->row('e2', '2026-12-09', -5000), $this->row('e3', '2026-12-01', 700)],
        );

        $this->assertSame([['b1'], ['e1'], true, 'ref'], [$out[0]['bank'], $out[0]['books'], $out[0]['sure'], $out[0]['why']]);
        // b1 also stood near e2, so this one is not sure.
        $this->assertSame([['b2'], ['e2'], false, 'near'], [$out[1]['bank'], $out[1]['books'], $out[1]['sure'], $out[1]['why']]);
        $this->assertCount(2, $out);
    }

    public function test_a_line_far_away_or_the_other_way_is_not_proposed_and_sums_are(): void
    {
        $this->assertSame([], Matcher::suggest([$this->row('b1', '2026-12-10', 5000)], [$this->row('e1', '2026-12-20', 5000), $this->row('e2', '2026-12-10', -5000)]));

        $out = Matcher::suggest([$this->row('b1', '2026-12-10', 6000)], [$this->row('e1', '2026-12-09', 1000), $this->row('e2', '2026-12-10', 5000), $this->row('e3', '2026-12-10', 400)]);
        $this->assertSame('sum', $out[0]['why']);
        $this->assertFalse($out[0]['sure']);
        $this->assertEqualsCanonicalizing(['e1', 'e2'], $out[0]['books']);

        // One entry that the bank took in two parts.
        $out = Matcher::suggest([$this->row('b1', '2026-12-10', -300), $this->row('b2', '2026-12-10', -200)], [$this->row('e1', '2026-12-10', -500)]);
        $this->assertEqualsCanonicalizing(['b1', 'b2'], $out[0]['bank']);
    }

    public function test_dates_and_years_are_not_references(): void
    {
        $this->assertSame(['r12345', 'rBKX9921A'], array_keys(Matcher::refs('Chq ০০১২৩৪৫ dt 05/12/2026 year 2026 no 12 bkx9921a')));
    }
}
