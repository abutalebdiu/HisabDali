<?php

namespace App\Modules\Vehicles\Support;

use App\Support\BanglaInput;

/**
 * M37.01 One key for a registration number, however it was typed:
 *
 *     "ঢাকা মেট্রো-থ ১১-২৩৪৫"  and  "Dhaka Metro Tha-11-2345"  →  DHAKAMETROTHA112345
 *
 * Plain PHP without the database, so every rule can be tested on its own.
 * Letters that are written alike in English stay apart: THA is থ (a CNG),
 * so ঠ gets a key of its own (TTHA), as ত (TTA) and দ (DDA) do. A word
 * nobody knows stays as it was typed. Added by hand (batch 21).
 */
final class RegNo
{
    /** Class letters of BRTA. */
    private const LETTERS = [
        'অ' => 'A', 'ই' => 'E', 'উ' => 'U', 'এ' => 'EE', 'ক' => 'KA', 'খ' => 'KHA', 'গ' => 'GA', 'ঘ' => 'GHA', 'চ' => 'CHA', 'ছ' => 'CHHA', 'জ' => 'JA', 'ঝ' => 'JHA',
        'ট' => 'TA', 'ঠ' => 'TTHA', 'ড' => 'DA', 'ঢ' => 'DHA', 'ত' => 'TTA', 'থ' => 'THA', 'দ' => 'DDA', 'ন' => 'NA', 'প' => 'PA', 'ফ' => 'PHA', 'ব' => 'BA', 'ভ' => 'BHA',
        'ম' => 'MA', 'য' => 'YA', 'র' => 'RA', 'ল' => 'LA', 'শ' => 'SHA', 'স' => 'SA', 'হ' => 'HA',
    ];

    /** Other English ways to write them. */
    private const SAME = ['VA' => 'BHA', 'FA' => 'PHA', 'AU' => 'A', 'I' => 'E', 'CTA' => 'CHA', 'METROPOLITAN' => 'METRO'];

    /** Places on the plate: Bangla => English, and the older or shorter names. */
    private const PLACES = [
        'মেট্রো' => 'METRO', 'মেট্র' => 'METRO', 'ঢাকা' => 'DHAKA', 'চট্ট' => 'CTG', 'চট্টগ্রাম' => 'CTG', 'রাজ' => 'RAJSHAHI', 'রাজশাহী' => 'RAJSHAHI', 'খুলনা' => 'KHULNA', 'সিলেট' => 'SYLHET', 'বরিশাল' => 'BARISHAL', 'রংপুর' => 'RANGPUR',
        'ময়মনসিংহ' => 'MYMENSINGH', 'গাজীপুর' => 'GAZIPUR', 'নারায়ণগঞ্জ' => 'NARAYANGANJ', 'নরসিংদী' => 'NARSINGDI', 'মানিকগঞ্জ' => 'MANIKGANJ', 'মুন্সীগঞ্জ' => 'MUNSHIGANJ', 'মুন্সিগঞ্জ' => 'MUNSHIGANJ', 'টাঙ্গাইল' => 'TANGAIL', 'কিশোরগঞ্জ' => 'KISHOREGANJ',
        'ফরিদপুর' => 'FARIDPUR', 'গোপালগঞ্জ' => 'GOPALGANJ', 'মাদারীপুর' => 'MADARIPUR', 'শরীয়তপুর' => 'SHARIATPUR', 'রাজবাড়ী' => 'RAJBARI', 'রাজবাড়ি' => 'RAJBARI', 'কুমিল্লা' => 'CUMILLA', 'ব্রাহ্মণবাড়িয়া' => 'BRAHMANBARIA', 'চাঁদপুর' => 'CHANDPUR', 'লক্ষ্মীপুর' => 'LAKSHMIPUR',
        'নোয়াখালী' => 'NOAKHALI', 'ফেনী' => 'FENI', 'কক্সবাজার' => 'COXSBAZAR', 'রাঙ্গামাটি' => 'RANGAMATI', 'রাঙামাটি' => 'RANGAMATI', 'বান্দরবান' => 'BANDARBAN', 'খাগড়াছড়ি' => 'KHAGRACHHARI', 'নাটোর' => 'NATORE', 'নওগাঁ' => 'NAOGAON', 'পাবনা' => 'PABNA',
        'সিরাজগঞ্জ' => 'SIRAJGANJ', 'বগুড়া' => 'BOGURA', 'জয়পুরহাট' => 'JOYPURHAT', 'চাঁপাইনবাবগঞ্জ' => 'CHAPAINAWABGANJ', 'দিনাজপুর' => 'DINAJPUR', 'ঠাকুরগাঁও' => 'THAKURGAON', 'পঞ্চগড়' => 'PANCHAGARH', 'নীলফামারী' => 'NILPHAMARI', 'লালমনিরহাট' => 'LALMONIRHAT',
        'কুড়িগ্রাম' => 'KURIGRAM', 'গাইবান্ধা' => 'GAIBANDHA', 'যশোর' => 'JASHORE', 'ঝিনাইদহ' => 'JHENAIDAH', 'মাগুরা' => 'MAGURA', 'নড়াইল' => 'NARAIL', 'কুষ্টিয়া' => 'KUSHTIA', 'চুয়াডাঙ্গা' => 'CHUADANGA', 'মেহেরপুর' => 'MEHERPUR', 'বাগেরহাট' => 'BAGERHAT', 'সাতক্ষীরা' => 'SATKHIRA',
        'পটুয়াখালী' => 'PATUAKHALI', 'ভোলা' => 'BHOLA', 'পিরোজপুর' => 'PIROJPUR', 'বরগুনা' => 'BARGUNA', 'ঝালকাঠি' => 'JHALOKATI', 'মৌলভীবাজার' => 'MOULVIBAZAR', 'হবিগঞ্জ' => 'HABIGANJ', 'সুনামগঞ্জ' => 'SUNAMGANJ', 'জামালপুর' => 'JAMALPUR', 'শেরপুর' => 'SHERPUR', 'নেত্রকোণা' => 'NETROKONA', 'নেত্রকোনা' => 'NETROKONA',
        'CHITTAGONG' => 'CTG', 'CHATTOGRAM' => 'CTG', 'CHATTA' => 'CTG', 'CHATTO' => 'CTG', 'CHITTA' => 'CTG', 'RAJ' => 'RAJSHAHI', 'BARISAL' => 'BARISHAL', 'COMILLA' => 'CUMILLA', 'BOGRA' => 'BOGURA', 'JESSORE' => 'JASHORE', 'COXBAZAR' => 'COXSBAZAR', 'NARAYANGONJ' => 'NARAYANGANJ',
        'JHALOKATHI' => 'JHALOKATI', 'JHALAKATHI' => 'JHALOKATI', 'KHAGRACHARI' => 'KHAGRACHHARI', 'KISHORGANJ' => 'KISHOREGANJ', 'NARSHINGDI' => 'NARSINGDI', 'JHENIDAH' => 'JHENAIDAH', 'NETRAKONA' => 'NETROKONA', 'MAULVIBAZAR' => 'MOULVIBAZAR', 'LAXMIPUR' => 'LAKSHMIPUR',
    ];

    /** The key, or null when there is no number in it at all. */
    public static function key(?string $typed): ?string
    {
        $text = mb_strtoupper(self::plain((string) $typed));
        $text = str_replace(["'", '’', '‘'], '', $text);
        $text = preg_replace(["/\bCOXS?\s+BAZAR\b/", "/\bCHAPAI\s+(NAWAB|NABAB)GANJ\b/", '/চাঁপাই\s+নবাবগঞ্জ/u'], ['COXSBAZAR', 'CHAPAINAWABGANJ', 'চাঁপাইনবাবগঞ্জ'], $text) ?? $text;
        preg_match_all('/[\p{L}\p{M}]+|\d+/u', $text, $found);
        $key = '';
        $places = self::places();

        foreach ($found[0] as $word) {
            $key .= $places[$word] ?? self::LETTERS[$word] ?? self::SAME[$word] ?? $word;
        }

        return $key === '' ? null : mb_substr($key, 0, 60);
    }

    /** As it is kept: single spaces, no space around a dash; digits stay as typed. */
    public static function clean(?string $typed): ?string
    {
        $text = trim(preg_replace(['/\s+/u', '/\s*[-–—]\s*/u'], [' ', '-'], self::plain((string) $typed, false)) ?? '');

        return $text === '' ? null : $text;
    }

    /** One way of writing for letters with more than one code, no invisible signs, English digits. */
    private static function plain(string $text, bool $digits = true): string
    {
        $text = str_replace(["\u{200B}", "\u{200C}", "\u{200D}", "\u{FEFF}", "\u{00A0}"], ['', '', '', '', ' '], $text);
        $text = class_exists(\Normalizer::class) ? (\Normalizer::normalize($text, \Normalizer::FORM_C) ?: $text) : $text;

        return $digits ? (string) BanglaInput::digits($text) : $text;
    }

    /** @return array<string, string> keyed by the words in the same way of writing as plain() gives */
    private static function places(): array
    {
        static $places = null;

        if ($places === null) {
            $places = [];

            foreach (self::PLACES as $word => $key) {
                $places[self::plain($word)] = $key;
            }
        }

        return $places;
    }
}
