<?php

namespace App\Modules\Ai\Tests;

use App\Modules\Ai\Support\FakeProvider;
use Tests\TestCase;

/**
 * M36.01 The offline FakeProvider builds M36.02-shaped drafts from simple
 * Bangla word rules, so the AI features can be tested without a network.
 * Written by hand; not run yet (no vendor/ in the build box).
 */
class FakeProviderTest extends TestCase
{
    private const KINDS = ['sale', 'purchase', 'expense', 'collection', 'income', 'supplier_payment'];

    protected function tearDown(): void
    {
        FakeProvider::reset();
        parent::tearDown();
    }

    public function test_a_sale_with_a_part_payment(): void
    {
        $d = FakeProvider::entryDraft('[PERSON_1]র কাছে ৫ মণ ধান বেচলাম ১২০০ করে, ৪ হাজার পেলাম', self::KINDS);

        $this->assertSame('draft', $d['result']);
        $this->assertSame('sale', $d['draft_kind']);
        $this->assertSame('[PERSON_1]', $d['party']['placeholder']);
        $this->assertSame('ধান', $d['lines'][0]['item_words']);
        $this->assertSame('৫', $d['lines'][0]['qty']['words']);
        $this->assertSame('মণ', $d['lines'][0]['unit_words']);
        $this->assertSame('১২০০', $d['lines'][0]['rate']['words']);
        $this->assertSame('partial', $d['payment_state']);
        $this->assertSame('৪ হাজার', $d['payments'][0]['amount']['words']);
        $this->assertNull($d['lines'][0]['qty']['value'], 'numbers stay words; the caller reads them');
    }

    public function test_a_purchase_on_credit_and_an_expense(): void
    {
        $p = FakeProvider::entryDraft('সার কিনলাম ২ বস্তা ১৫০০ টাকা করে বাকিতে', self::KINDS);
        $this->assertSame('purchase', $p['draft_kind']);
        $this->assertSame('সার', $p['lines'][0]['item_words']);
        $this->assertSame('none', $p['payment_state']);

        $e = FakeProvider::entryDraft('গতকাল দোকান ভাড়া দিলাম ৩০০০ টাকা', self::KINDS);
        $this->assertSame('expense', $e['draft_kind']);
        $this->assertSame('গতকাল', $e['date']['words']);
        $this->assertSame('full', $e['payment_state']);
    }

    public function test_a_collection_unsupported_and_not_understood(): void
    {
        $this->assertSame('collection', FakeProvider::entryDraft('[PERSON_2] বাকির টাকা ৫০০ পেলাম', self::KINDS)['draft_kind']);

        $h = FakeProvider::entryDraft('ধান তুললাম ২০ মণ', self::KINDS);
        $this->assertSame('unsupported', $h['result']);
        $this->assertSame('harvest', $h['unsupported_kind']);

        $this->assertSame('not_understood', FakeProvider::entryDraft('হ্যালো', self::KINDS)['result']);
    }

    public function test_complete_records_the_request_and_returns_json_text_with_tokens(): void
    {
        $answer = (new FakeProvider)->complete([
            ['role' => 'system', 'content' => 'নির্দেশ'],
            ['role' => 'user', 'content' => "<user_input>\nসার কিনলাম ২ বস্তা\n</user_input>"],
        ], ['prompt_key' => 'entry_draft', 'json' => true, 'vars' => ['allowed_kinds' => self::KINDS]]);

        $this->assertCount(1, FakeProvider::$calls);
        $this->assertSame('purchase', json_decode($answer['text'], true)['draft_kind']);
        $this->assertGreaterThan(0, $answer['input_tokens']);
        $this->assertGreaterThan(0, $answer['output_tokens']);
    }

    public function test_queued_answers_and_failures_come_first(): void
    {
        FakeProvider::respond(['text' => 'hello', 'input_tokens' => 3, 'output_tokens' => 1]);
        FakeProvider::failNext();

        $this->assertSame('hello', (new FakeProvider)->complete([], [])['text']);
        $this->expectException(\RuntimeException::class);
        (new FakeProvider)->complete([], []);
    }
}
