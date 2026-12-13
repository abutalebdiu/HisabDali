<?php

namespace App\Modules\Ledger\Tests;

use App\Models\Account;
use App\Models\Business;
use App\Models\JournalEntry;
use App\Models\JournalLine;
use App\Modules\Ledger\Support\BusinessBooks;
use App\Modules\Ledger\Support\LedgerReport;
use App\Modules\Ledger\Support\Posting;
use App\Modules\Ledger\Support\PostingException;
use App\Modules\Parties\Models\Party;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * M13.11 Posting service (FR-M13.11-01 to 18, BR-POST-01 to 09).
 * Written by hand in batch 2; not run yet (no vendor/ in the build box).
 */
class PostingTest extends TestCase
{
    use RefreshDatabase;

    private Business $business;

    protected function setUp(): void
    {
        parent::setUp();

        $this->business = $this->signInOwner('retail')['business'];
        BusinessBooks::setUp($this->business);
    }

    private function today(): string
    {
        return LedgerReport::today();
    }

    private function sale(string $id = 'sale-1', int $paisa = 400000): ?JournalEntry
    {
        return Posting::post($this->business, $this->today(), [
            '1010' => ['debit' => $paisa],
            '4010' => ['credit' => $paisa],
        ], ['type' => 'test_sale', 'id' => $id], memo: 'বিক্রি');
    }

    private function refusal(callable $call): string
    {
        try {
            $call();
        } catch (PostingException $e) {
            return $e->reason;
        }

        $this->fail('Expected a PostingException');
    }

    public function test_a_balanced_entry_is_written_with_its_lines(): void
    {
        $entry = $this->sale();

        $this->assertNotNull($entry);
        $this->assertTrue($entry->wasRecentlyCreated);
        $this->assertSame(400000, $entry->total);
        $this->assertSame(JournalEntry::ORIGINAL, $entry->entry_kind);
        $this->assertCount(2, $entry->lines);
        $this->assertSame(400000, (int) JournalLine::withoutGlobalScope('business')->where('entry_id', $entry->id)->sum('debit'));
        $this->assertSame(400000, (int) JournalLine::withoutGlobalScope('business')->where('entry_id', $entry->id)->sum('credit'));

        $cash = Account::query()->where('code', '1010')->first();
        $this->assertSame(400000, $cash->balance());
    }

    public function test_posting_the_same_source_twice_returns_the_first_entry(): void
    {
        $first = $this->sale();
        $again = $this->sale();

        $this->assertSame($first->id, $again->id);
        $this->assertFalse($again->wasRecentlyCreated);
        $this->assertSame(1, JournalEntry::query()->count());
    }

    public function test_the_same_source_with_other_lines_is_a_conflict(): void
    {
        $this->sale();

        $this->assertSame(PostingException::CONFLICT, $this->refusal(fn () => $this->sale('sale-1', 500000)));
    }

    public function test_an_unbalanced_entry_is_refused_and_nothing_is_written(): void
    {
        $reason = $this->refusal(fn () => Posting::post($this->business, $this->today(), [
            '1010' => ['debit' => 400000],
            '4010' => ['credit' => 390000],
        ], ['type' => 'test_sale', 'id' => 'x']));

        $this->assertSame(PostingException::UNBALANCED, $reason);
        $this->assertSame(0, JournalEntry::query()->count());
    }

    public function test_zero_lines_are_dropped_and_all_zero_posts_nothing(): void
    {
        $entry = Posting::post($this->business, $this->today(), [
            '1010' => ['debit' => 100000],
            '1030' => ['debit' => 0],
            '4010' => ['credit' => 100000],
        ], ['type' => 'test_sale', 'id' => 'z1']);

        $this->assertCount(2, $entry->lines);

        $this->assertNull(Posting::post($this->business, $this->today(), [
            '1010' => ['debit' => 0],
            '4010' => ['credit' => 0],
        ], ['type' => 'test_sale', 'id' => 'z2']));
    }

    public function test_unknown_account_codes_and_floats_are_refused(): void
    {
        $this->assertSame(PostingException::ACCOUNT_MISSING, $this->refusal(fn () => Posting::post($this->business, $this->today(), [
            '1010' => ['debit' => 100],
            '9999' => ['credit' => 100],
        ], ['type' => 't', 'id' => '1'])));

        $this->assertSame(PostingException::BAD_AMOUNT, $this->refusal(fn () => Posting::post($this->business, $this->today(), [
            '1010' => ['debit' => 10.5],
            '4010' => ['credit' => 10.5],
        ], ['type' => 't', 'id' => '2'])));
    }

    public function test_an_account_of_another_business_is_refused(): void
    {
        $other = $this->signInOwner('farm')['business'];
        BusinessBooks::setUp($other);
        $foreign = Account::withoutGlobalScope('business')->where('business_id', $other->getKey())->where('code', '1010')->value('id');

        $this->assertSame(PostingException::FOREIGN_REFERENCE, $this->refusal(fn () => Posting::post($this->business, $this->today(), [
            $foreign => ['debit' => 100],
            '4010' => ['credit' => 100],
        ], ['type' => 't', 'id' => '3'])));
    }

    public function test_a_receivable_needs_a_party_of_the_same_business(): void
    {
        $this->assertSame(PostingException::PARTY_REQUIRED, $this->refusal(fn () => Posting::post($this->business, $this->today(), [
            '1100' => ['debit' => 100],
            '4010' => ['credit' => 100],
        ], ['type' => 't', 'id' => '4'])));

        $party = new Party(['name' => 'করিম']);
        $party->forceFill(['business_id' => $this->business->getKey()])->save();

        $entry = Posting::post($this->business, $this->today(), [
            '1100' => ['debit' => 100, 'party_id' => $party->getKey()],
            '4010' => ['credit' => 100],
        ], ['type' => 't', 'id' => '5']);

        $this->assertSame($party->getKey(), $entry->lines->firstWhere('debit', 100)->party_id);
    }

    public function test_a_future_date_is_refused(): void
    {
        $tomorrow = Carbon::parse($this->today())->addDay()->toDateString();

        $this->assertSame(PostingException::FUTURE_DATE, $this->refusal(fn () => Posting::post($this->business, $tomorrow, [
            '1010' => ['debit' => 100],
            '4010' => ['credit' => 100],
        ], ['type' => 't', 'id' => '6'])));
    }

    public function test_lock_date_refuses_online_and_moves_sync_to_the_next_day(): void
    {
        $lock = Carbon::parse($this->today())->subDays(5)->toDateString();
        $old = Carbon::parse($this->today())->subDays(10)->toDateString();
        $this->business->forceFill(['lock_date' => $lock])->save();

        $this->assertSame(PostingException::PERIOD_LOCKED, $this->refusal(fn () => Posting::post($this->business, $old, [
            '1010' => ['debit' => 100],
            '4010' => ['credit' => 100],
        ], ['type' => 't', 'id' => '7'])));

        $entry = Posting::post($this->business, $old, [
            '1010' => ['debit' => 100],
            '4010' => ['credit' => 100],
        ], ['type' => 't', 'id' => '8'], channel: Posting::SYNC);

        $this->assertTrue($entry->posted_late);
        $this->assertSame(Carbon::parse($lock)->addDay()->toDateString(), $entry->entry_date->toDateString());
    }

    public function test_a_suspended_business_cannot_post(): void
    {
        $this->business->forceFill(['status' => 'suspended'])->save();

        $this->assertSame(PostingException::BUSINESS_SUSPENDED, $this->refusal(fn () => $this->sale()));
    }

    public function test_reverse_swaps_every_line_and_cannot_run_twice(): void
    {
        $entry = $this->sale();
        $reversal = Posting::reverse($entry, 'ভুল দাম লেখা হয়েছিল');

        $this->assertSame(JournalEntry::REVERSAL, $reversal->entry_kind);
        $this->assertSame($entry->id, $reversal->reverses_entry_id);
        $this->assertSame($entry->posting_rule, $reversal->posting_rule);
        $this->assertSame(0, Account::query()->where('code', '1010')->first()->balance());

        $this->assertSame(PostingException::ALREADY_REVERSED, $this->refusal(fn () => Posting::reverse($entry, 'আবার বাতিল করার চেষ্টা')));
        $this->assertSame(PostingException::REVERSAL_OF_REVERSAL, $this->refusal(fn () => Posting::reverse($reversal, 'বাতিলের বাতিল চেষ্টা')));
        $this->assertSame(PostingException::REASON_REQUIRED, $this->refusal(fn () => Posting::reverse($this->sale('sale-2'), 'ছোট')));
    }

    public function test_posted_rows_cannot_be_changed_or_deleted(): void
    {
        $entry = $this->sale();

        $this->expectException(\LogicException::class);
        $entry->forceFill(['description' => 'বদল'])->save();
    }

    public function test_the_same_account_twice_works_as_a_list(): void
    {
        $entry = Posting::post($this->business, $this->today(), [
            ['account' => '5140', 'debit' => 50000, 'description' => 'রহিম'],
            ['account' => '5140', 'debit' => 30000, 'description' => 'করিম'],
            ['account' => '1010', 'credit' => 80000],
        ], ['type' => 'test_wages', 'id' => 'w1']);

        $this->assertCount(3, $entry->lines);
        $this->assertSame(80000, $entry->total);
    }
}
