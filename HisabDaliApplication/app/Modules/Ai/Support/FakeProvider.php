<?php

namespace App\Modules\Ai\Support;

use App\Support\BanglaInput;
use RuntimeException;
use Throwable;

/**
 * The default AI provider adapter (THE AI CONTRACT): deterministic, no
 * network, no cost. Added by hand. It lets the pilot screens and the tests
 * run before a real provider is chosen (OI-147, gate G7).
 *
 * For the prompt key "entry_draft" it reads the masked user input (inside
 * <user_input> … </user_input>) with simple Bangla keyword rules and answers
 * with a JSON draft in the output schema of M36.02 (BR-M36.02-12):
 *
 *     {"result": "draft", "draft_kind": "sale", "unsupported_kind": null,
 *      "date": {"words": "গতকাল", "guess": null}, "party": {"placeholder": "[PERSON_1]", "name_words": null},
 *      "lines": [{"item_ref": null, "item_words": "ধান", "category_ref": null, "category_words": null,
 *                 "qty": {"words": "৫", "value": null}, "unit_words": "মণ",
 *                 "rate": {"words": "১২০০", "value": null}, "rate_unit_words": null, "amount": null}],
 *      "discount": null, "payment_state": "partial",
 *      "payments": [{"account_ref": null, "account_words": null, "amount": {"words": "৪ হাজার", "value": null}}],
 *      "operation_ref": null, "operation_words": null, "asset_ref": null, "asset_words": null,
 *      "meta": {"supplier_memo_no": null}, "unhandled_words": [], "remainder_text": null}
 *
 * Like a real model it gives only the WORDS of numbers ("value" stays null):
 * the server reads them (FR-M36.01-15). A kind outside vars.allowed_kinds
 * gives result "unsupported"; no money words give "not_understood".
 * For "photo_draft" (M36.03) it does not look at the picture: it gives a fixed paper
 * (photoDraft()) that fits vars.paper and vars.allowed_kinds, so the page can be tried.
 * For "dues_reminder" (M36.05) it gives one fixed message for each tone.
 * For "question" (M36.04) it picks the work by words (AiQuestions\Support\QuestionRules).
 * For "ad_writer" and "ad_reply" (M80.17) it gives a fixed sample, marked নমুনা.
 * Any other prompt key gets a short fixed text (or {"result": "ok"} as JSON).
 *
 * Tests: FakeProvider::$calls holds every request (to check that only masked
 * text was sent); queue an answer or a failure with respond() / failNext().
 */
final class FakeProvider implements PictureProvider
{
    /** @var list<array{messages: array, opts: array}> */
    public static array $calls = [];

    /** @var list<array|Throwable> queued answers for tests */
    private static array $queue = [];

    private const KINDS = [
        'sale' => ['বেচলাম', 'বেচেছি', 'বেচা', 'বিক্রি', 'বেচি', 'sold', 'sale'],
        'purchase' => ['কিনলাম', 'কিনেছি', 'কেনা', 'ক্রয়', 'কিনি', 'bought', 'purchase'],
        'supplier_payment' => ['শোধ করলাম', 'পরিশোধ', 'শোধ দিলাম', 'বাকি দিলাম'],
        'collection' => ['আদায়', 'উসুল', 'শোধ করল', 'শোধ করেছে', 'জমা দিল', 'বাকি দিল', 'বাকির টাকা', 'বাকি টাকা'],
        'income' => ['আয়', 'ভাড়া পেলাম', 'পেলাম'],
        'expense' => ['খরচ', 'বিল', 'মজুরি', 'ভাড়া দিলাম', 'দিলাম', 'কাটলাম', 'expense'],
    ];

    private const UNSUPPORTED = [
        'harvest' => ['তুললাম', 'কাটা হলো', 'ফসল তোলা'],
        'transfer' => ['থেকে তুললাম', 'ব্যাংকে রাখলাম', 'ট্রান্সফার'],
        'loan' => ['ধার নিলাম', 'ঋণ', 'লোন'],
        'return' => ['ফেরত'],
    ];

    private const UNITS = ['মণ', 'কেজি', 'কেজির', 'গ্রাম', 'টন', 'বস্তা', 'লিটার', 'টি', 'টা', 'পিস', 'হালি', 'ডজন', 'আঁটি', 'শতক', 'বিঘা', 'ঘণ্টা', 'দিন'];

    private const NUMBER_WORDS = 'বারোশো|পাঁচশ|চল্লিশ|পঞ্চাশ|নব্বই|ত্রিশ|সত্তর|হাজার|আড়াই|সাড়ে|সোয়া|পৌনে|বারো|দেড়|পাঁচ|তিন|চার|দুই|ছয়|সাত|আশি|ষাট|বিশ|দশ|আট|নয়|এক|লাখ|শো|শ';

    public function complete(array $messages, array $opts): array
    {
        self::$calls[] = ['messages' => $messages, 'opts' => $opts];

        if (self::$queue !== []) {
            $next = array_shift(self::$queue);
            if ($next instanceof Throwable) {
                throw $next;
            }

            return $next + ['text' => '', 'input_tokens' => 0, 'output_tokens' => 0];
        }

        $input = self::userInput($messages);
        $prompt = (string) ($opts['prompt_key'] ?? '');

        if ($prompt === 'entry_draft') {
            $text = json_encode(self::entryDraft($input, (array) (($opts['vars'] ?? [])['allowed_kinds'] ?? [])), JSON_UNESCAPED_UNICODE);
        } elseif ($prompt === 'photo_draft') {
            $text = json_encode(self::photoDraft((array) ($opts['vars'] ?? [])), JSON_UNESCAPED_UNICODE);
        } elseif ($prompt === 'crop_photo') {
            // M27.01 (batch 25): a sample answer, whatever the picture is: the first entry of the list.
            $first = preg_match('/^\s*- (\S+) = /', (string) (((array) (($opts['vars'] ?? [])['menu'] ?? []))[0] ?? ''), $m) ? $m[1] : null;
            $text = json_encode($first === null ? ['result' => 'none', 'guesses' => []] : ['result' => 'guess', 'guesses' => [['key' => $first, 'sure' => 'middle', 'seen' => 'পাতায় দাগ দেখা যাচ্ছে (নমুনা উত্তর)']]], JSON_UNESCAPED_UNICODE);
        } elseif ($prompt === 'dues_reminder') {
            $text = json_encode(['message' => self::duesReminder((string) (($opts['vars'] ?? [])['tone'] ?? 'plain'))], JSON_UNESCAPED_UNICODE);
        } elseif ($prompt === 'question') {
            $text = json_encode(\App\Modules\AiQuestions\Support\QuestionRules::pick($input), JSON_UNESCAPED_UNICODE);
        } elseif ($prompt === 'ad_writer') {
            $text = json_encode(self::adDraft((array) ($opts['vars'] ?? [])), JSON_UNESCAPED_UNICODE);
        } elseif ($prompt === 'ad_reply') {
            $text = json_encode(['reply' => 'জি, ধন্যবাদ। বিজ্ঞাপনে যা লেখা আছে তা দেখে নিন, আর কিছু জানার থাকলে লিখুন। (নমুনা উত্তর)'], JSON_UNESCAPED_UNICODE);
        } elseif (! empty($opts['json'])) {
            $text = json_encode(['result' => 'ok', 'echo' => $input], JSON_UNESCAPED_UNICODE);
        } else {
            $text = 'ঠিক আছে: '.$input;
        }

        return [
            'text' => (string) $text,
            'input_tokens' => self::tokens(implode("\n", array_column($messages, 'content'))),
            'output_tokens' => self::tokens((string) $text),
        ];
    }

    public function takesPictures(): bool
    {
        return true;
    }

    /** M80.17 (batch 48): a sample ad, whatever the picture is: the first category of the list and the first condition. @return array<string, mixed> */
    public static function adDraft(array $vars): array
    {
        $first = fn (string $list) => preg_match('/([a-z0-9_]+) = /', (string) (((array) ($vars[$list] ?? []))[0] ?? ''), $m) ? $m[1] : null;

        return [
            'result' => 'ok', 'title' => 'নমুনা শিরোনাম: ছবির জিনিসটা', 'description' => 'এটা নমুনা লেখা, এখানে আসল AI যুক্ত নেই। ছবিতে যেমন দেখা যাচ্ছে জিনিসটা তেমনই। আরও কিছু জানতে চাইলে চ্যাটে লিখুন।',
            'category' => $first('categories'), 'condition' => $first('conditions'), 'brand' => null, 'model' => null, 'fields' => ['colour' => 'কালো'], 'unsure' => ['colour'],
        ];
    }

    // ---------------------------------------------------------------- photo draft (M36.03)

    /**
     * A sample paper, the same whatever the picture is. A challan has no prices.
     *
     * @param  array{paper?: string, allowed_kinds?: list<string>, today?: string}  $vars
     * @return array<string, mixed>
     */
    public static function photoDraft(array $vars): array
    {
        $paper = (string) ($vars['paper'] ?? 'unsure');
        $allowed = (array) ($vars['allowed_kinds'] ?? []);
        $order = $paper === 'memo' ? ['sale', 'collection'] : ['purchase', 'expense', 'sale', 'supplier_payment', 'collection', 'income'];
        $kind = null;
        foreach ($order as $candidate) {
            if (in_array($candidate, $allowed, true)) {
                $kind = $candidate;
                break;
            }
        }

        $day = preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', (string) ($vars['today'] ?? ''), $m) ? $m[3].'/'.$m[2].'/'.$m[1] : null;
        $n = fn (?string $words) => $words === null ? null : ['words' => $words, 'value' => null];
        $prices = $paper !== 'challan';
        $text = $prices
            ? ['নমুনা কৃষি ভান্ডার', 'তারিখ: '.$day, 'ইউরিয়া সার ২ বস্তা দর ১৪০০ ২৮০০/-', 'ডিএপি সার ১ বস্তা দর ১২০০ ১২০০/-', 'মোট ৪০০০/-', 'জমা ৩০০০/-']
            : ['নমুনা কৃষি ভান্ডার', 'চালান', 'তারিখ: '.$day, 'ইউরিয়া সার ২ বস্তা', 'ডিএপি সার ১ বস্তা'];

        $lines = $kind === 'expense' || $kind === 'income'
            ? [['category_words' => 'সার', 'amount' => $n('৪০০০/-')]]
            : [
                ['item_words' => 'ইউরিয়া সার', 'qty' => $n('২'), 'unit_words' => 'বস্তা', 'rate' => $n($prices ? '১৪০০' : null), 'amount' => $n($prices ? '২৮০০/-' : null)],
                ['item_words' => 'ডিএপি সার', 'qty' => $n('১'), 'unit_words' => 'বস্তা', 'rate' => $n($prices ? '১২০০' : null), 'amount' => $n($prices ? '১২০০/-' : null)],
            ];

        return [
            'result' => $kind === null ? 'unsupported' : 'draft', 'draft_kind' => $kind, 'unsupported_kind' => $kind === null ? 'other' : null,
            'paper_text' => $text, 'date' => ['words' => $day], 'party' => ['name_words' => 'নমুনা কৃষি ভান্ডার'],
            'lines' => $lines, 'discount' => null, 'total' => $n($prices ? '৪০০০/-' : null),
            'payment_state' => $prices ? 'partial' : 'unknown',
            'payments' => $prices ? [['account_words' => null, 'amount' => $n('৩০০০/-')]] : [],
            'meta' => ['supplier_memo_no' => null, 'receipt_no' => null], 'unsure' => [], 'unhandled_words' => [],
        ];
    }

    // ---------------------------------------------------------------- tests

    /** Queue the next answer (['text' => …, 'input_tokens' => …, 'output_tokens' => …]). */
    public static function respond(array $answer): void
    {
        self::$queue[] = $answer;
    }

    /** Make the next call fail as a provider error would. */
    public static function failNext(?Throwable $e = null): void
    {
        self::$queue[] = $e ?? new RuntimeException('fake provider error');
    }

    public static function reset(): void
    {
        self::$calls = [];
        self::$queue = [];
    }

    // ---------------------------------------------------------------- entry draft rules

    /** @return array<string, mixed> a draft in the M36.02 output schema */
    public static function entryDraft(string $input, array $allowedKinds = []): array
    {
        $empty = [
            'result' => 'not_understood', 'draft_kind' => null, 'unsupported_kind' => null,
            'date' => ['words' => null, 'guess' => null], 'party' => ['placeholder' => null, 'name_words' => null],
            'lines' => [], 'discount' => null, 'payment_state' => 'unknown', 'payments' => [],
            'operation_ref' => null, 'operation_words' => null, 'asset_ref' => null, 'asset_words' => null,
            'meta' => ['supplier_memo_no' => null], 'unhandled_words' => [], 'remainder_text' => null,
        ];
        $text = trim($input);

        foreach (self::UNSUPPORTED as $kind => $words) {
            if (self::has($text, $words)) {
                return ['result' => 'unsupported', 'unsupported_kind' => $kind] + $empty;
            }
        }

        $kind = null;
        foreach (self::KINDS as $candidate => $words) {
            if (self::has($text, $words)) {
                $kind = $candidate;
                break;
            }
        }

        // "পেলাম" from a person the business knows is money collected, not income.
        if ($kind === 'income' && ! self::has($text, ['আয়', 'ভাড়া পেলাম']) && preg_match('/\[PERSON_\d+\]/u', $text)) {
            $kind = 'collection';
        }

        $numbers = self::numbers($text);
        if ($kind === null || $numbers === []) {
            return $empty;
        }

        if ($allowedKinds !== [] && ! in_array($kind, $allowedKinds, true)) {
            return ['result' => 'unsupported', 'unsupported_kind' => 'other'] + $empty;
        }

        $draft = ['result' => 'draft', 'draft_kind' => $kind] + $empty;
        $draft['date'] = ['words' => self::dateWords($text), 'guess' => null];

        if (preg_match('/\[PERSON_\d+\]/u', $text, $m)) {
            $draft['party'] = ['placeholder' => $m[0], 'name_words' => null];
        }

        $qty = $rate = $paid = null;
        $unit = $item = null;
        foreach ($numbers as $n) {
            if ($qty === null && $n['unit'] !== null) {
                $qty = $n;
                $unit = $n['unit'];
                $item = $n['next'];
            } elseif ($rate === null && $n['rate']) {
                $rate = $n;
            } elseif ($paid === null && $n['paid']) {
                $paid = $n;
            }
        }

        if (in_array($kind, ['sale', 'purchase'], true)) {
            $line = self::line($item ?? self::firstPlainWord($text), $qty, $unit, $rate);
            if ($qty === null && $rate === null) {
                $line['amount'] = ['words' => $numbers[0]['words'], 'value' => null];
            }
            $draft['lines'] = [$line];
            $draft['payment_state'] = match (true) {
                self::has($text, ['বাকিতে', 'বাকি রইল', 'বাকি থাকল']) => 'none',
                self::has($text, ['নগদ', 'সব টাকা', 'পুরো টাকা']) => 'full',
                $paid !== null => 'partial',
                default => 'unknown',
            };
            if ($paid !== null) {
                $draft['payments'] = [self::payment($paid, $text)];
            }
        } elseif (in_array($kind, ['expense', 'income'], true)) {
            $amount = $paid ?? $numbers[0];
            $draft['lines'] = [[
                'item_ref' => null, 'item_words' => null, 'category_ref' => null, 'category_words' => self::categoryWords($text, $amount),
                'qty' => null, 'unit_words' => null, 'rate' => null, 'rate_unit_words' => null,
                'amount' => ['words' => $amount['words'], 'value' => null],
            ]];
            $draft['payment_state'] = 'full';
            $draft['payments'] = [self::payment($amount, $text)];
        } else {
            $amount = $paid ?? $numbers[0];
            $draft['payment_state'] = 'full';
            $draft['payments'] = [self::payment($amount, $text)];
        }

        return $draft;
    }

    private static function line(?string $item, ?array $qty, ?string $unit, ?array $rate): array
    {
        return [
            'item_ref' => null, 'item_words' => $item, 'category_ref' => null, 'category_words' => null,
            'qty' => $qty ? ['words' => $qty['words'], 'value' => null] : null,
            'unit_words' => $unit,
            'rate' => $rate ? ['words' => $rate['words'], 'value' => null] : null,
            'rate_unit_words' => null,
            'amount' => null,
        ];
    }

    private static function payment(array $n, string $text): array
    {
        $account = null;
        foreach (['বিকাশ', 'নগদে', 'রকেট', 'ব্যাংক', 'ক্যাশ'] as $word) {
            if (str_contains($text, $word)) {
                $account = $word;
                break;
            }
        }

        return ['account_ref' => null, 'account_words' => $account, 'amount' => ['words' => $n['words'], 'value' => null]];
    }

    /**
     * Every number in the text, as words, with what follows it: a unit
     * ("৫ মণ"), "করে" (a rate) or a money verb (a payment).
     *
     * @return list<array{words: string, unit: ?string, next: ?string, rate: bool, paid: bool}>
     */
    private static function numbers(string $text): array
    {
        $w = self::NUMBER_WORDS;
        $edgeL = '(?<![\p{L}\p{M}0-9০-৯_])';
        $edgeR = '(?![\p{L}\p{M}])';
        $digits = '[0-9০-৯](?:[0-9০-৯]|[,.](?=[0-9০-৯]))*(?:\s*(?:হাজার|লাখ|শো|শ)'.$edgeR.')?';
        $spoken = '(?:'.$w.')(?:শো|শ)?(?:\s+(?:'.$w.')(?:শো|শ)?)*'.$edgeR;

        if (! preg_match_all('/'.$edgeL.'(?:'.$digits.'|'.$spoken.')/u', $text, $m, PREG_OFFSET_CAPTURE)) {
            return [];
        }

        $out = [];
        foreach ($m[0] as [$words, $offset]) {
            $after = ltrim(substr($text, $offset + strlen($words)));
            $words = trim($words);
            if ($words === '') {
                continue;
            }
            $next = preg_split('/[\s,।]+/u', $after) ?: [];
            $unit = isset($next[0]) && in_array($next[0], self::UNITS, true) ? $next[0] : null;

            $out[] = [
                'words' => $words,
                'unit' => $unit,
                'next' => $unit !== null && isset($next[1]) && $next[1] !== '' && ! self::isVerb($next[1]) && ! preg_match('/[0-9০-৯\[]|টাকা|করে/u', $next[1]) ? $next[1] : null,
                'rate' => (bool) preg_match('/^(?:টাকা\s+)?(?:করে|দরে)/u', $after),
                'paid' => (bool) preg_match('/^(?:টাকা\s+)?(?:পেলাম|পেয়েছি|দিলাম|দিয়েছি|দিল|দিয়েছে|জমা|নিলাম|নগদ)/u', $after),
            ];
        }

        return $out;
    }

    private static function isVerb(string $word): bool
    {
        foreach (array_merge(...array_values(self::KINDS)) as $verb) {
            if (str_starts_with($word, explode(' ', $verb)[0])) {
                return true;
            }
        }

        return false;
    }

    private static function categoryWords(string $text, array $amount): ?string
    {
        $words = preg_split('/[\s,।]+/u', trim(str_replace($amount['words'], ' ', $text))) ?: [];
        foreach ($words as $word) {
            if ($word !== '' && ! preg_match('/[0-9০-৯\[\]]|টাকা|দিলাম|খরচ|পেলাম|আজ|গতকাল|কাল|বাবদ/u', $word)) {
                return $word;
            }
        }

        return null;
    }

    /** First word that is not a number, a placeholder, a money word or a verb: the item in "সার কিনলাম ২ বস্তা". */
    private static function firstPlainWord(string $text): ?string
    {
        foreach (preg_split('/[\s,।]+/u', $text) ?: [] as $word) {
            if ($word !== '' && ! preg_match('/[0-9০-৯\[\]]|টাকা|করে|আজ|গতকাল|বাকি/u', $word)
                && ! self::isVerb($word) && ! in_array($word, self::UNITS, true)) {
                return $word;
            }
        }

        return null;
    }

    private static function dateWords(string $text): ?string
    {
        foreach (['গতকাল', 'গত কাল', 'পরশু', 'আজকে', 'আজ', 'কাল'] as $word) {
            if (str_contains($text, $word)) {
                return $word;
            }
        }

        return preg_match('/[0-9০-৯]{1,2}\s*তারিখে?/u', $text, $m) ? $m[0] : null;
    }

    private static function has(string $text, array $words): bool
    {
        foreach ($words as $word) {
            if (mb_stripos($text, $word) !== false) {
                return true;
            }
        }

        return false;
    }

    private static function userInput(array $messages): string
    {
        $last = '';
        foreach ($messages as $message) {
            if (($message['role'] ?? '') === 'user') {
                $last = (string) ($message['content'] ?? '');
            }
        }

        if (preg_match('/<user_input>(.*?)<\/user_input>/su', $last, $m)) {
            return trim($m[1]);
        }

        return trim($last);
    }

    /** About one token per four characters, at least one. */
    private static function tokens(string $text): int
    {
        return max(1, (int) ceil(mb_strlen((string) BanglaInput::text($text)) / 4));
    }

    private static function duesReminder(string $tone): string
    {
        return match ($tone) {
            'soft' => 'আসসালামু আলাইকুম <NAME>। <BUSINESS>-এ আপনার <AMOUNT> টাকা বাকি আছে। সুবিধামতো দিয়ে দিলে উপকার হয়। যোগাযোগ: <PHONE>',
            'firm' => '<NAME>, <BUSINESS>-এ আপনার <AMOUNT> টাকা অনেক দিন ধরে বাকি। অনুগ্রহ করে দ্রুত পরিশোধ করুন বা আজই কথা বলুন: <PHONE>',
            default => '<NAME>, <BUSINESS>-এ আপনার বাকি <AMOUNT> টাকা। দয়া করে পরিশোধ করুন। যোগাযোগ: <PHONE>',
        };
    }
}
