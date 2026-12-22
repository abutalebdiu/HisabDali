<?php

namespace App\Modules\AiDrafts\Support;

/**
 * Settings of M36.02 (entry draft), M36.03 (from a photo) and M36.08 (quality check) from
 * config('hisabdali.ai_drafts.*'), with the defaults below used until the
 * lead copies this block into config/hisabdali.php (batch 7 report,
 * CONFIG). Code reads these settings only through here.
 *
 * The SRS names them ai.entry.* and ai.quality.* / ai.review.* in the
 * platform settings registry (BR-M24.01-04); they are [PROPOSED] values.
 */
final class AiDraftSettings
{
    public const DEFAULTS = [
        // FR-M36.02-03 platform list of draft kinds (ai.entry.draft_types); income and supplier_payment are [PROPOSED, OI-151].
        'draft_types' => ['sale', 'purchase', 'expense', 'collection', 'income', 'supplier_payment'],
        // BR-M36.01-01 check 5: 1 to 500 characters after normalising (ai.max_input_chars).
        'max_input_chars' => 500,
        // ai.entry.draft_ttl_hours: an open draft can be answered or confirmed this long; then the hourly job closes it (timeout).
        'draft_ttl_hours' => 24,
        // ai.entry.history_days: "আগের খসড়া" lists the user's own drafts of these days (FR-M36.02-24).
        'history_days' => 30,
        // ai.entry.max_lines: item lines of a sale / purchase, category lines of an expense / income, payment lines.
        'max_lines' => ['sale' => 10, 'purchase' => 10, 'expense' => 5, 'income' => 5, 'payments' => 3],
        // ai.entry.max_candidates: a "choose" question shows at most this many records.
        'max_candidates' => 3,
        // BR-M36.02-04 name matching (ai.entry.match_auto, match_margin, match_candidate): trigram similarity 0–1.
        'match_auto' => 0.60,
        'match_margin' => 0.15,
        'match_candidate' => 0.45,
        // Words that may trail a name ("করিম ভাই") and are tried with and without (ai.name_honorifics, OI-152).
        'name_honorifics' => ['ভাই', 'ভাইয়া', 'সাহেব', 'সাব', 'মিয়া', 'মিঞা', 'চাচা', 'কাকা', 'মামা', 'দা', 'দাদা', 'বাবু', 'আপা', 'ভাবি', 'বু'],
        // Bangla case endings cut from a name or item word before matching ("করিমের" → "করিম", "রহিমকে" → "রহিম").
        'case_endings' => ['দের', 'য়ের', 'এর', 'ের', 'কে', 'রে', 'র', 'ে'],
        // BR-M36.02-05 unit words → units.key (spoken forms).
        'unit_words' => [
            'মণ' => 'maund', 'মন' => 'maund', 'maund' => 'maund',
            'কেজি' => 'kg', 'কিলো' => 'kg', 'kg' => 'kg',
            'বস্তা' => 'bag', 'bag' => 'bag',
            'লিটার' => 'litre', 'litre' => 'litre', 'liter' => 'litre',
            'পিস' => 'piece', 'টা' => 'piece', 'টি' => 'piece', 'piece' => 'piece',
            'হালি' => 'hali', 'টন' => 'ton', 'গ্রাম' => 'gram', 'ডজন' => 'dozen',
        ],
        // BR-M36.02-06 payment account words → account code (1010 cash, 1030 bKash, 1031 Nagad; bank = the only active bank account).
        'account_words' => [
            'cash' => ['নগদ টাকা', 'নগদ টাকায়', 'ক্যাশ', 'হাতে হাতে', 'হাতে', 'cash'],
            'bkash' => ['বিকাশে', 'বিকাশ', 'bkash'],
            'nagad_wallet' => ['নগদ ওয়ালেট', 'নগদ নম্বরে', 'নগদ অ্যাপে', 'nagad'],
            'nagad_word' => ['নগদে', 'নগদ'],
            'bank' => ['ব্যাংকে', 'ব্যাংক', 'চেকে', 'bank'],
        ],
        'account_codes' => ['cash' => '1010', 'bkash' => '1030', 'nagad_wallet' => '1031'],
        // BR-M36.02-09 words that mean "paid in full" and "nothing paid now".
        'paid_full_words' => ['পুরো টাকা', 'সব টাকা', 'পুরো দাম', 'নগদে বেচলাম', 'নগদে বিক্রি', 'নগদে কিনলাম'],
        'paid_none_words' => ['বাকিতে', 'বাকি রাখলাম', 'পরে দেবে', 'পরে দেব', 'পরে দিব', 'পুরোটা বাকি'],
        // "মোট"/"total" before a number marks a spoken total, compared only.
        // MSG-M36.02-24: a total above this many paisa gets a "large amount" warning (does not block).
        'large_amount_paisa' => 10000000,
        // A date more than this many days ago is not taken (BR-M36.02-08, "unparsed").
        'max_past_days' => 366,
        // Web stand-in for the app's 20 s wait (ai.entry.app_timeout_seconds) — passed to the gateway as a hint only.
        'timeout_seconds' => 20,
        'per_page' => 25,
        // Masked text and drafts are kept this long, then cleared (ai_logs retention, M26.06).
        'log_days' => 90,
        // Discard reasons a user may tap (BR-M36.08-02) and the system ones.
        'user_reasons' => ['wrong_kind', 'wrong_amount', 'wrong_quantity', 'wrong_party', 'wrong_item', 'wrong_date', 'not_understood', 'changed_mind', 'other'],
        'system_reasons' => ['superseded', 'timeout', 'consent_withdrawn', 'module_off'],

        // M36.08 (BR-M36.08-08).
        // M36.03 (batch 11) entry draft from a photo of a receipt, memo or challan.
        'photo' => [
            // Photos of one paper in one request (at most ai.pictures.max).
            'max_pages' => 3,
            // The upload: size, kinds and longest side before we shrink it (the browser shrinks it first when it can).
            'max_kb' => 8192,
            'mimes' => ['jpg', 'jpeg', 'png', 'webp'],
            'upload_max_side' => 6000,
            // What we keep and send: a new JPEG without EXIF (place, phone), longest side in pixels and quality.
            'keep_side' => 2000,
            'quality' => 82,
            // Encrypted on this private disk.
            'disk' => 'local',
            // What the paper is => the kinds of entry it may become.
            'papers' => [
                'receipt' => ['purchase', 'expense', 'supplier_payment'],
                'memo' => ['sale', 'collection'],
                'challan' => ['purchase'],
                'unsure' => ['purchase', 'expense', 'sale', 'collection', 'supplier_payment', 'income'],
            ],
            // Item lines of one paper (a typed sentence takes fewer: max_lines).
            'max_lines' => ['sale' => 20, 'purchase' => 20],
            // Letters of the paper kept with the draft, masked.
            'text_max' => 2000,
            // Short unit words printed on papers => a word of unit_words.
            'unit_words' => ['pcs' => 'piece', 'pc' => 'piece', 'ltr' => 'litre', 'lt' => 'litre', 'gm' => 'গ্রাম', 'g' => 'গ্রাম', 'dz' => 'ডজন', 'doz' => 'ডজন', 'mon' => 'maund', 'মণঃ' => 'maund'],
            // The person agrees to this text at every upload: a picture cannot be masked before it goes out.
            'notice_version' => '2026-12',
            // Seconds to wait for the answer.
            'timeout_seconds' => 25,
            // Photos of a draft that was discarded or failed are deleted after this many days; those of a saved entry stay with it.
            'unused_keep_days' => 7,
            // Bills like this one already in the books shown on the card.
            'similar_max' => 3,
            // M36.08: slower than a sentence, so its own time target.
            'target_ms' => 20000,
        ],

        'quality' => [
            'window_days' => 7,
            'min_sample' => 30,
            'min_unchanged_rate' => 60.00,
            'max_failure_rate' => 10.00,
            // A canary prompt version more than this many points below the active one raises an alert.
            'canary_gap' => 10.00,
            // ai.target_seconds × 1000: p90 latency over a day above this raises an alert.
            'target_ms' => 5000,
            'max_period_days' => 92,
            'cache_minutes' => 10,
            // Weeks shown in the weekly table of the dashboard.
            'weeks_shown' => 8,
        ],
        'review' => [
            'weekly_sample_size' => 50,
            // Share of the sample from discarded (wrong) and edited drafts; the rest (random_share) from unchanged ones.
            'discarded_share' => 40.00,
            'edited_share' => 40.00,
            'random_share' => 20.00,
            'skip_reason' => [10, 250],
            'note_max' => 500,
            'eval_max' => 1000,
            'max_error_fields' => 20,
            'per_page' => 25,
        ],
    ];

    public static function get(string $key): mixed
    {
        return config('hisabdali.ai_drafts.'.$key, data_get(self::DEFAULTS, $key));
    }

    /** @return array{0: int, 1: int} */
    public static function range(string $key): array
    {
        $value = array_values((array) self::get($key));

        return [(int) ($value[0] ?? 0), (int) ($value[1] ?? 0)];
    }

    /** @return list<string> */
    public static function list(string $key): array
    {
        return array_values(array_map('strval', (array) self::get($key)));
    }
}
