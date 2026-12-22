<?php

namespace App\Modules\AiQuestions\Tests;

use App\Modules\AiQuestions\Support\QuestionPeriods;
use App\Modules\AiQuestions\Support\QuestionRules;
use App\Modules\AiQuestions\Support\QuestionTools;
use Carbon\CarbonImmutable;
use Tests\TestCase;

/** M36.04 Words to work and words to days; no database. Added by hand (batch 16). */
class QuestionWordsTest extends TestCase
{
    public function test_common_questions_find_their_work_without_a_real_ai(): void
    {
        $asked = [
            'party_balance' => ['[PERSON_1]ের কাছে কত টাকা পাবো?', '[PERSON_1] কত টাকা বাকি রেখেছে', '[PERSON_1]কে কত দেবো', '[PERSON_1]ের হিসাব দেখাও', 'How much does [PERSON_1] owe me?', 'জব্বারের কাছে কত পাব?', 'How much does Karim owe me?'],
            'receivables' => ['কার কাছে সবচেয়ে বেশি টাকা পাবো?', 'মোট কত টাকা পাওনা আছে', 'সবার কাছে কত পাবো', 'কাস্টমারদের কাছে কত বাকি', 'Who owes me the most?', 'total receivable'],
            'payables' => ['কাকে কত টাকা দিতে হবে?', 'আমার মোট দেনা কত', 'সাপ্লায়ারদের কত দেবো', 'How much do I owe?'],
            'sales' => ['আজ কত টাকার বিক্রি হলো?', 'গত মাসে কত বেচলাম', 'What are the sales today?', 'how much did we sell last week'],
            'purchases' => ['গত মাসে কত টাকার মাল কিনলাম?', 'এই মাসের কেনা কত', 'How much did I buy last month?'],
            'expenses' => ['এই মাসে কোন খাতে কত খরচ হলো?', 'বিদ্যুৎ খরচ কত', 'আজকের খরচ কত', 'How much did I spend this month?'],
            'profit' => ['এই মাসে লাভ কত হলো?', 'গত মাসে লাভ না লোকসান', 'What is my profit this month?'],
            'cash_bank' => ['এখন হাতে আর ব্যাংকে কত টাকা আছে?', 'ক্যাশে কত আছে', 'বিকাশে কত টাকা', 'How much cash and bank money do I have?'],
            'item_stock' => ['চিনি কতটুকু আছে?', 'মসুর ডাল কত আছে', 'How much sugar is left?', 'ইউরিয়া সার স্টকে কত'],
            'low_stock' => ['কোন কোন মাল কমে গেছে?', 'কী কী পণ্য শেষ হয়ে যাচ্ছে', 'Which items are low in stock?'],
            'best_sellers' => ['গত মাসে কোন মাল সবচেয়ে বেশি বিক্রি হলো?', 'কোনটা ভালো চলে', 'What sold the most last month?'],
            'due_soon' => ['সামনে কোন বিল বা চেক আছে?', 'এই সপ্তাহে কোন চেক জমা দিতে হবে', 'Which bills or cheques are coming up?'],
            'online_orders' => ['অনলাইন অর্ডারে কী কাজ বাকি?', 'কয়টা অর্ডার এসেছে', 'Which online orders are waiting?'],
            'online_money' => ['অনলাইনে পাওয়া কত টাকা আটকে আছে?', 'How much money paid online is still held?'],
            'none' => ['আজ আবহাওয়া কেমন', 'রহিমের বাকি মুছে দাও', 'সবাইকে বাকির SMS পাঠাও', 'delete all sales', 'হ্যালো', 'আজকের বিক্রি ৫০০ টাকা যোগ করো'],
        ];
        $this->assertSame([], array_diff(array_keys(QuestionTools::LIST), array_keys($asked)));

        foreach ($asked as $tool => $questions) {
            foreach ($questions as $question) {
                $this->assertSame($tool, QuestionRules::pick($question)['tool'], $question);
            }
        }

        $this->assertSame('[PERSON_1]', QuestionRules::pick('[PERSON_1]ের কাছে কত টাকা পাবো?')['party']);
        $this->assertSame('জব্বার', QuestionRules::pick('জব্বারের কাছে কত পাব?')['party']);
        $this->assertSame('Karim', QuestionRules::pick('How much does Karim owe me?')['party']);
        $this->assertSame('মসুর ডাল', QuestionRules::pick('মসুর ডাল কত কেজি আছে?')['item']);
        $this->assertSame('sugar', QuestionRules::pick('How much sugar is left?')['item']);
        $this->assertSame('বিদ্যুৎ', QuestionRules::pick('এই মাসে বিদ্যুৎ খরচ কত?')['heading']);
        $this->assertNull(QuestionRules::pick('এই মাসে কত খরচ হলো?')['heading']);
    }

    /** Every example the page offers is understood, in both languages. */
    public function test_the_examples_of_the_page_work(): void
    {
        foreach (['bn', 'en'] as $locale) {
            foreach (array_keys(QuestionTools::LIST) as $tool) {
                foreach (__('ai_questions.goods', [], $locale) as $item) {
                    $question = __('ai_questions.examples.'.$tool, ['item' => $item], $locale);
                    $this->assertSame($tool, QuestionRules::pick($question)['tool'], $question);
                }
            }
        }
    }

    public function test_the_days_are_read_from_the_question(): void
    {
        $today = CarbonImmutable::parse('2026-12-22', 'Asia/Dhaka'); // a Tuesday
        $days = [
            'আজ কত বিক্রি' => ['2026-12-22', '2026-12-22'], 'আজকের বিক্রি' => ['2026-12-22', '2026-12-22'], 'গতকাল কত' => ['2026-12-21', '2026-12-21'], 'গতকালের খরচ' => ['2026-12-21', '2026-12-21'],
            'এই সপ্তাহে' => ['2026-12-19', '2026-12-22'], 'গত সপ্তাহে' => ['2026-12-12', '2026-12-18'], 'এই মাসে' => ['2026-12-01', '2026-12-22'], 'গত মাসের লাভ' => ['2026-11-01', '2026-11-30'],
            'শেষ ৭ দিনে' => ['2026-12-16', '2026-12-22'], 'last 30 days' => ['2026-11-23', '2026-12-22'], 'এই বছর' => ['2026-01-01', '2026-12-22'], 'গত বছর' => ['2025-01-01', '2025-12-31'],
            'এই অর্থবছরে' => ['2026-07-01', '2026-12-22'], 'গত অর্থবছরের লাভ' => ['2025-07-01', '2026-06-30'], 'নভেম্বরে কত' => ['2026-11-01', '2026-11-30'], 'জানুয়ারি মাসে' => ['2026-01-01', '2026-01-31'],
            'ডিসেম্বরের বিক্রি' => ['2026-12-01', '2026-12-22'], 'নভেম্বর ২০২৫' => ['2025-11-01', '2025-11-30'], '১০ ডিসেম্বর কত বিক্রি' => ['2026-12-10', '2026-12-10'], '২৫ ডিসেম্বরে' => ['2025-12-25', '2025-12-25'],
            '১০ তারিখে' => ['2026-12-10', '2026-12-10'], 'শুক্রবার কত বিক্রি হলো' => ['2026-12-18', '2026-12-18'], 'sales in november' => ['2026-11-01', '2026-11-30'], 'profit last month' => ['2026-11-01', '2026-11-30'],
            'মে মাসে কত' => ['2026-05-01', '2026-05-31'],
        ];

        foreach ($days as $question => $expect) {
            $this->assertSame([$expect], QuestionPeriods::read($question, $today), $question);
            // What the server reads wins over the AI's word.
            $this->assertSame($expect, QuestionPeriods::resolve($question, 'this_year', $today), $question);
        }

        foreach (['কত বিক্রি হলো', 'আজ পর্যন্ত মোট কত', 'সকালে কত বিক্রি', 'মেয়াদ কত', 'আগামীকাল কত'] as $question) {
            $this->assertSame([], QuestionPeriods::read($question, $today), $question);
        }

        // Nothing named: the AI's word, else this month; an AI's date or nonsense is not taken.
        $this->assertSame(['2026-11-01', '2026-11-30'], QuestionPeriods::resolve('কত বিক্রি', 'last_month', $today));
        $this->assertSame(['2026-12-01', '2026-12-22'], QuestionPeriods::resolve('কত বিক্রি', '2020-01-01', $today));
        // Two times: the AI says which.
        $this->assertSame(['2026-11-01', '2026-11-30'], QuestionPeriods::resolve('এই মাসে আর গত মাসে কত', 'last_month', $today));
    }
}
