<?php

namespace App\Modules\DuesAssist\Support;

use App\Models\Business;
use App\Models\User;
use App\Modules\Ai\Support\AiGateway;
use App\Modules\Parties\Models\Party;
use App\Modules\Parties\Support\PartySms;
use App\Support\BanglaInput;

/**
 * M36.05 The words of one reminder. The AI writes them with the places
 * <AMOUNT>, <BUSINESS>, <PHONE> and <NAME> in them and is told only the tone
 * and how things stand: no name, number or amount is sent to it. The server
 * looks at what came back and puts the real figures in. When the AI is off,
 * at its limit or answers badly, a ready text of the same tone is used.
 * Nothing is sent here. Added by hand (batch 15).
 */
final class DuesMessage
{
    public const FEATURE = 'dues_reminder';

    public const TONES = ['soft', 'plain', 'firm'];

    private const PLACES = ['<AMOUNT>', '<BUSINESS>', '<PHONE>', '<NAME>'];

    /**
     * @param  array<string, mixed>  $row  DuesOrder::of()
     * @return array{text: string, by: string, note: ?string} by: ai or ready; note: why it is not the AI's
     */
    public static function draft(Business $business, User $user, Party $party, array $row, string $tone, ?string $extra, ?string $requestId): array
    {
        $vars = [
            'tone' => $tone,
            'age' => (string) __('dues_assist.ages.'.match (true) {
                (int) $row['oldest_age'] >= 90 => 'long', (int) $row['oldest_age'] >= 30 => 'month', default => 'short'
            }, [], 'bn'),
            'promise_broken' => $row['promise_state'] === 'broken',
            'reminded' => $row['reminded_days'] !== null && $row['reminded_days'] < 30,
            'max_chars' => (int) DuesAssistSettings::get('ai_chars'),
        ] + (filled($extra) ? ['text' => $extra] : []);

        $answer = AiGateway::complete($business, $user, self::FEATURE, self::FEATURE, $vars,
            ['json' => true, 'required_keys' => ['message'], 'permission' => 'core.party.reminder.create', 'client_request_id' => $requestId]);
        $words = $answer->ok && is_string($answer->json['message'] ?? null) ? self::usable($answer->json['message']) : null;

        if ($words !== null) {
            return ['text' => self::fill($words, $business, $party, (int) $row['due']), 'by' => 'ai', 'note' => null];
        }

        return [
            'text' => self::ready($business, $party, (int) $row['due'], $tone),
            'by' => 'ready',
            // The module being off is a choice, not something to tell every time.
            'note' => $answer->error === 'module_disabled' ? null : (string) ($answer->ok ? __('dues_assist.ai_odd') : $answer->message),
        ];
    }

    /** The ready text of a tone. */
    public static function ready(Business $business, Party $party, int $due, string $tone): string
    {
        return self::fill((string) __('dues_assist.ready.'.$tone, [], 'bn'), $business, $party, $due);
    }

    /** The AI's words when they keep to the rules: the amount and the shop once, no figure or link of its own, no threat; else null. */
    public static function usable(string $words): ?string
    {
        $words = trim((string) preg_replace('/\s+/u', ' ', (string) BanglaInput::text($words)));
        $rest = str_replace(self::PLACES, '', $words);

        $bad = substr_count($words, '<AMOUNT>') !== 1 || substr_count($words, '<BUSINESS>') !== 1 || substr_count($words, '<PHONE>') > 1 || substr_count($words, '<NAME>') > 1
            || preg_match('/[0-9০-৯<>\[\]{}]/u', $rest) || preg_match('~https?:|www\.|\.com~i', $rest)
            || mb_strlen($words) > 2 * (int) DuesAssistSettings::get('ai_chars') || self::threat($words) !== null;

        return $bad ? null : $words;
    }

    /** A word a reminder must not have, or null. */
    public static function threat(string $text): ?string
    {
        foreach ((array) DuesAssistSettings::get('not_allowed') as $word) {
            if (mb_stripos($text, $word) !== false) {
                return $word;
            }
        }

        return null;
    }

    private static function fill(string $words, Business $business, Party $party, int $due): string
    {
        $amount = '৳'.preg_replace('/\.(00|০০)$/u', '', PartySms::amount($due));
        $text = strtr($words, ['<AMOUNT>' => $amount, '<BUSINESS>' => (string) $business->name, '<PHONE>' => PartySms::contact($business), '<NAME>' => (string) $party->name]);

        // "৳২,৫০০ টাকা" says it twice.
        return str_replace([$amount.' টাকা', $amount.'টাকা'], $amount, $text);
    }
}
