<?php

namespace App\Modules\AiDrafts\Tests;

use App\Modules\Ai\Support\FakeProvider;
use App\Modules\AiDrafts\Models\AiDraft;
use App\Modules\AiDrafts\Support\AiJson;
use App\Modules\AiDrafts\Support\DraftDiff;
use App\Modules\AiDrafts\Support\NameMatch;
use App\Modules\AiDrafts\Support\QualityMeasures;
use App\Modules\AiDrafts\Support\SpokenDates;
use App\Modules\AiDrafts\Support\SpokenNumbers;
use App\Modules\StaffLeaving\Support\MoneyWords;
use Carbon\CarbonImmutable;
use Tests\TestCase;

/**
 * M36.02 / M36.08 helpers without the database: Bangla spoken numbers and
 * dates, name matching, the model answer's normalising, the change check of
 * BR-M36.08-02 and the BR-M36.08-01 rates. Written by hand; not run in the
 * build box (no vendor/). The expected values were checked there with plain
 * php against the same classes.
 */
class AiDraftsSupportTest extends TestCase
{
    public function test_spoken_numbers_read_digits_words_and_fractions(): void
    {
        $cases = [
            '১২০০' => '1200', '৪ হাজার' => '4000', 'দেড় হাজার' => '1500', 'সাড়ে ছয় হাজার' => '6500',
            'পাঁচশ' => '500', '১ লাখ ২০ হাজার' => '120000', 'আড়াই' => '2.5', 'পৌনে দুই হাজার' => '1750',
            '১,০০,০০০' => '100000', '৫.৫' => '5.5', '৬০০০ টাকায়' => '6000', 'এক হাজার দুইশ' => '1200', '৫টা' => '5',
        ];

        foreach ($cases as $words => $value) {
            $this->assertSame($value, SpokenNumbers::read($words), $words);
        }

        $this->assertSame(['5', '6000', '2000'], SpokenNumbers::all('আজ রহিমের কাছে ৫ মণ ধান বিক্রি করলাম ৬০০০ টাকায়, ২০০০ বাকি'));
        $this->assertTrue(SpokenNumbers::said('4000', 'করিম মিয়ার কাছে ৫ মণ ধান বেচলাম ১২০০ করে, ৪ হাজার পেলাম'));
        $this->assertFalse(SpokenNumbers::said('4500', 'করিম মিয়ার কাছে ৫ মণ ধান বেচলাম ১২০০ করে, ৪ হাজার পেলাম'));
    }

    /** Batch 27: "পঁয়ষট্টি" was not read: its end was taken for "টি", and য় comes in two spellings. */
    public function test_every_number_word_is_read_in_both_spellings(): void
    {
        $one = ["\u{09AF}\u{09BC}" => "\u{09DF}", "\u{09A1}\u{09BC}" => "\u{09DC}", "\u{09A2}\u{09BC}" => "\u{09DD}"];
        $both = fn (string $w) => array_unique([strtr($w, array_flip($one)), strtr($w, $one)]);
        $reads = function (string $words, string $value) use ($both) {
            foreach ($both($words) as $spelling) {
                $this->assertSame($value, SpokenNumbers::read($spelling), $words.' '.bin2hex($spelling));
                $this->assertSame([$value], SpokenNumbers::all('রহিমকে '.$spelling.' টাকা দিলাম'), $words);
            }
        };

        for ($n = 0; $n <= 100; $n++) {
            $reads(MoneyWords::number($n, 'bn'), (string) $n);
            $this->assertSame((string) $n, SpokenNumbers::read(MoneyWords::number($n, 'en')));
        }

        foreach ([
            'পয়ষট্টি হাজার' => '65000', 'উনত্রিশ' => '29', 'কুড়ি' => '20', 'দুই কোটি পঁয়ষট্টি লাখ' => '26500000', '১ কোটি' => '10000000', 'এক লাখ বিয়াল্লিশ হাজার নয়শ ছিয়ানব্বই' => '142996',
            'সাড়ে তিনশ' => '350', 'দেড়শ' => '150', 'আড়াইশো' => '250', 'আড়াই হাজার' => '2500', 'সোয়া লাখ' => '125000', 'সোয়া এক লাখ' => '125000', 'পৌনে চার হাজার' => '3750', 'আধা' => '0.5', 'সাড়ে সাত লাখ' => '750000',
            'পঁয়ষট্টিটা' => '65', 'ষাটটি' => '60', 'একষট্টি টি' => '61',
        ] as $words => $value) {
            $reads($words, $value);
        }
    }

    public function test_spoken_dates_follow_the_tense_and_never_guess_a_future_day(): void
    {
        $today = CarbonImmutable::create(2026, 12, 14);
        $cases = [
            'আজ রহিমের কাছে বিক্রি করলাম' => ['2026-12-14', 'ok'],
            'গতকাল সার কিনলাম' => ['2026-12-13', 'ok'],
            'কাল করিম দিল' => ['2026-12-13', 'ok'],
            'পরশু বেচলাম' => ['2026-12-12', 'ok'],
            'গত শুক্রবার দিলাম' => ['2026-12-11', 'ok'],
            '২০ তারিখে সেচের খরচ' => ['2026-11-20', 'ok'],
            '১০ ডিসেম্বর' => ['2026-12-10', 'ok'],
            'আগামীকাল দেবে' => ['2026-12-15', 'check'],
            'ধান বেচলাম' => ['2026-12-14', 'default'],
        ];

        foreach ($cases as $text => [$date, $state]) {
            $r = SpokenDates::resolve(null, $text, $today);
            $this->assertSame($date, $r['date'], $text);
            $this->assertSame($state, $r['state'], $text);
        }

        $this->assertSame('choose', SpokenDates::resolve(null, 'কাল দেবে', $today)['state'], '"কাল" with a future verb asks');
    }

    public function test_names_match_with_case_endings_and_ask_between_two(): void
    {
        $parties = ['p12' => 'করিম মিয়া', 'p91' => 'করিম উদ্দিন', 'p5' => 'রহিম', 'p7' => 'জামাল হোসেন'];

        $this->assertSame(['state' => 'ok', 'id' => 'p5', 'candidates' => []], NameMatch::decide(NameMatch::rank('রহিমের', $parties)));
        $this->assertSame('p12', NameMatch::decide(NameMatch::rank('করিম মিয়ার', $parties))['id']);

        $two = NameMatch::decide(NameMatch::rank('করিম', $parties));
        $this->assertSame('choose', $two['state']);
        $this->assertSame(['p12', 'p91'], $two['candidates']);

        $this->assertSame('new', NameMatch::decide(NameMatch::rank('রফিক', $parties))['state']);
    }

    public function test_the_model_answer_is_normalised_and_an_unmasked_name_kept_as_words(): void
    {
        $ai = AiJson::normalize(FakeProvider::entryDraft('আজ [PERSON_1] কাছে ৫ মণ ধান বিক্রি করলাম ৬০০০ টাকায়, ২০০০ বাকি', ['sale', 'purchase', 'expense']));
        $this->assertSame('draft', $ai['result']);
        $this->assertSame('sale', $ai['draft_kind']);

        // The gateway puts the name back in place of the placeholder.
        $ai = AiJson::normalize(['result' => 'draft', 'draft_kind' => 'collection', 'party' => ['placeholder' => 'রহিম']]);
        $this->assertNull($ai['party']['placeholder']);
        $this->assertSame('রহিম', $ai['party']['name_words']);

        $this->assertSame('not_understood', AiJson::normalize(null)['result']);
        $this->assertSame('unsupported', AiJson::normalize(FakeProvider::entryDraft('আজ ২০ মণ ধান তুললাম'))['result']);
    }

    public function test_a_changed_trusted_field_is_an_edit_and_a_filled_question_is_not(): void
    {
        $original = [
            'values' => [
                'voucher_date' => '2026-12-14', 'party_id' => 'p5', 'payment_state' => null, 'discount' => null,
                'lines' => [['item_id' => 'i1', 'qty' => '5', 'unit_id' => 'u1', 'rate' => '1200', 'amount' => '6000']],
                'payments' => [],
            ],
            'fields' => [
                'voucher_date' => ['state' => 'ok'], 'party' => ['state' => 'matched'],
                'lines.0.item' => ['state' => 'matched'], 'lines.0.qty' => ['state' => 'ok'], 'lines.0.unit' => ['state' => 'ok'],
                'lines.0.rate' => ['state' => 'check'], 'payment_state' => ['state' => 'missing'],
            ],
        ];

        $same = DraftDiff::compare($original, $original['values']);
        $this->assertSame([], $same['edited']);
        $this->assertContains('lines.rate', $same['resolved'], 'an amber field kept as it was is "resolved"');

        $final = $original['values'];
        $final['lines'][0]['qty'] = '6';
        $final['payment_state'] = 'full';
        $diff = DraftDiff::compare($original, $final);
        $this->assertSame(['lines.qty'], $diff['edited']);
        $this->assertContains('payment_state', $diff['resolved']);

        $this->assertSame(['voucher_date', 'party', 'lines.item', 'lines.qty', 'lines.unit'], DraftDiff::draftFields($original['fields']));
    }

    public function test_quality_rates_round_half_up_and_a_zero_denominator_gives_none(): void
    {
        $this->assertSame('66.67', QualityMeasures::rate(2, 3));
        $this->assertSame('12.50', QualityMeasures::rate(1, 8));
        $this->assertNull(QualityMeasures::rate(0, 0));
        $this->assertSame(2, QualityMeasures::percentile([1, 2, 3, 4], 50));
        $this->assertNull(QualityMeasures::percentile([], 90));

        $now = CarbonImmutable::now();
        $row = fn (string $status, ?string $reason = null, array $more = []) => $more + [
            'id' => 'x', 'user_id' => 'u', 'ai_call_id' => null, 'status' => $status, 'discard_reason' => $reason,
            'draft_kind' => 'sale', 'prompt_version' => 'v1', 'latency_ms' => 1000, 'cost_paisa' => 10,
            'draft_fields' => ['party', 'lines.qty'], 'edited_fields' => [], 'resolved_fields' => [], 'created_at' => $now,
        ];
        $m = QualityMeasures::measure([
            $row(AiDraft::CONFIRMED),
            $row(AiDraft::CHANGED, null, ['edited_fields' => ['lines.qty']]),
            $row(AiDraft::DISCARDED, 'changed_mind'),
            $row(AiDraft::DISCARDED, 'wrong_amount'),
            $row(AiDraft::FAILED, null, ['latency_ms' => null]),
            $row(AiDraft::DRAFTED),
        ], $now, false);

        $this->assertSame([1, 1, 2, 1, 1, 1, 4, 6], [$m['U'], $m['E'], $m['X'], $m['X_cm'], $m['F'], $m['P'], $m['D'], $m['C']]);
        $this->assertSame('25.00', $m['unchanged_rate']);
        $this->assertSame('50.00', $m['wrong_rate'], 'E + X_w over D');
        $this->assertSame('16.67', $m['failure_rate']);
        $this->assertSame(30, $m['cost_per_confirmed_paisa'], '60 paisa over 2 confirmed');
    }
}
