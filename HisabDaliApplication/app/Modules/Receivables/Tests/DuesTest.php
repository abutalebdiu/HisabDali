<?php

namespace App\Modules\Receivables\Tests;

use App\Models\Business;
use App\Modules\Ledger\Support\Posting;
use App\Modules\Parties\Models\Party;
use App\Modules\Receivables\Support\DuesBook;
use Carbon\Carbon;
use Database\Seeders\UnitSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * M13.04 "পাওনা-দেনা": groups, sides, oldest-first ageing, reversals left
 * out, advances on the other side (SRS R1 Part 4b BR-M13.04-01 to -06).
 * Written by hand in batch 4; not run yet (no vendor/ in the build box).
 * Entries are posted straight through Posting so the test does not depend
 * on the sales and purchase screens.
 */
class DuesTest extends TestCase
{
    use RefreshDatabase;

    private Business $business;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        $this->seed(UnitSeeder::class);
        $this->business = $this->signInOwner('farm')['business'];
    }

    private function party(string $name): Party
    {
        $party = new Party(['name' => $name]);
        $party->forceFill(['business_id' => $this->business->getKey()])->save();

        return $party;
    }

    private function day(int $ago): string
    {
        return Carbon::now('Asia/Dhaka')->subDays($ago)->toDateString();
    }

    /** Post a two-line entry; the party goes on the receivable or payable line. */
    private function postEntry(string $date, string $debit, string $credit, int $paisa, Party $party)
    {
        return Posting::post($this->business, $date, [
            ['account' => $debit, 'debit' => $paisa, 'party_id' => (string) $party->getKey()],
            ['account' => $credit, 'credit' => $paisa, 'party_id' => (string) $party->getKey()],
        ], ['type' => 'test', 'id' => uniqid()], memo: 'পরীক্ষা');
    }

    private function rows(?string $asOf = null): array
    {
        return DuesBook::rows((string) $this->business->getKey(), $asOf ?? $this->day(0));
    }

    public function test_a_part_payment_settles_the_oldest_item_first(): void
    {
        $matin = $this->party('মতিন');
        $this->postEntry($this->day(16), '1100', '4090', 50000, $matin);
        $this->postEntry($this->day(7), '1100', '4090', 40000, $matin);
        $this->postEntry($this->day(6), '1010', '1100', 50000, $matin);

        $rows = $this->rows();
        $this->assertCount(1, $rows);
        $this->assertSame('customer', $rows[0]['group']);
        $this->assertSame(DuesBook::RECEIVE, $rows[0]['side']);
        $this->assertSame(40000, $rows[0]['amount']);
        $this->assertSame($this->day(7), $rows[0]['oldest']);
        $this->assertSame(7, $rows[0]['items'][0]['age']);
    }

    public function test_more_paid_than_owed_becomes_an_advance_on_the_other_side(): void
    {
        $karim = $this->party('করিম মিয়া');
        $this->postEntry($this->day(10), '1100', '4090', 50000, $karim);
        $this->postEntry($this->day(1), '1010', '1100', 100000, $karim);

        $row = $this->rows()[0];
        $this->assertSame(DuesBook::PAY, $row['side']);
        $this->assertTrue($row['advance']);
        $this->assertSame(50000, $row['amount']);
        $this->assertSame($this->day(1), $row['oldest']);
    }

    public function test_a_reversed_entry_and_its_reversal_are_both_left_out(): void
    {
        $babul = $this->party('বাবুল');
        $first = $this->postEntry($this->day(40), '5130', '2010', 220000, $babul);
        $this->postEntry($this->day(31), '5130', '2010', 220000, $babul);
        Posting::reverse($first, 'ভুল করে লেখা হয়েছিল');

        $row = $this->rows()[0];
        $this->assertSame('supplier', $row['group']);
        $this->assertSame(220000, $row['amount']);
        $this->assertSame(31, $row['items'][0]['age']);
        $this->assertSame(220000, $row['buckets']['31_90']);
    }

    public function test_buckets_follow_the_edges_30_and_90(): void
    {
        $this->assertSame('0_30', DuesBook::bucket(30));
        $this->assertSame('31_90', DuesBook::bucket(31));
        $this->assertSame('31_90', DuesBook::bucket(90));
        $this->assertSame('91_plus', DuesBook::bucket(91));
    }

    public function test_wages_and_advance_are_netted_into_one_row(): void
    {
        $kalam = $this->party('কালাম');
        $this->postEntry($this->day(5), '1110', '1010', 100000, $kalam);
        $this->postEntry($this->day(2), '5140', '2020', 60000, $kalam);

        $rows = $this->rows();
        $this->assertCount(1, $rows);
        $this->assertSame('wages', $rows[0]['group']);
        $this->assertSame(DuesBook::RECEIVE, $rows[0]['side']);
        $this->assertSame(40000, $rows[0]['amount']);
    }

    public function test_a_party_in_two_groups_has_two_rows_and_counts_once_in_the_totals(): void
    {
        $matin = $this->party('মতিন');
        $this->postEntry($this->day(3), '1100', '4090', 40000, $matin);
        $this->postEntry($this->day(2), '1120', '1010', 800000, $matin);

        $result = DuesBook::filter($this->rows(), ['group' => 'all', 'sort' => 'amount_desc']);
        $this->assertCount(2, $result['rows']);
        $this->assertSame(840000, $result['totals']['receive']['amount']);
        $this->assertSame(1, $result['totals']['receive']['parties']);
        $this->assertSame('loans', $result['rows'][0]['group']);
    }

    public function test_an_earlier_as_of_date_leaves_later_lines_out(): void
    {
        $matin = $this->party('মতিন');
        $this->postEntry($this->day(10), '1100', '4090', 40000, $matin);
        $this->postEntry($this->day(2), '1010', '1100', 40000, $matin);

        $this->assertSame([], $this->rows());
        $this->assertSame(40000, $this->rows($this->day(5))[0]['amount']);
    }

    public function test_the_page_lists_and_filters_rows_and_the_party_page_builds_the_reminder(): void
    {
        $karim = $this->party('করিম মিয়া');
        $harun = $this->party('হারুন');
        $this->postEntry($this->day(9), '1100', '4090', 50000, $karim);
        $this->postEntry($this->day(4), '5130', '2010', 120000, $harun);

        $this->get(route('panel.dues.index'))->assertOk()->assertSee('করিম মিয়া')->assertSee('হারুন');
        $this->get(route('panel.dues.index', ['side' => 'pay']))->assertOk()->assertSee('হারুন')->assertDontSee('করিম মিয়া');
        $this->get(route('panel.dues.index', ['q' => 'করিম']))->assertOk()->assertDontSee('হারুন');
        $this->get(route('panel.dues.show', $karim))->assertOk()->assertViewHas('reminder', fn ($text) => str_contains((string) $text, 'করিম মিয়া'));
        $this->get(route('panel.dues.show', $harun))->assertOk()->assertViewHas('reminder', null);
    }

    public function test_the_empty_page_says_nobody_owes_anything(): void
    {
        $this->get(route('panel.dues.index'))->assertOk()->assertSee(__('dues.empty'));
    }
}
