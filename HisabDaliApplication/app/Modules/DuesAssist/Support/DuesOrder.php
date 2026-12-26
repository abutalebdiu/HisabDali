<?php

namespace App\Modules\DuesAssist\Support;

use App\Models\Business;
use App\Modules\Ledger\Support\Money;
use App\Modules\Parties\Models\Party;
use App\Modules\Parties\Models\PartyReminderLog;
use App\Modules\Parties\Support\DuesAge;
use App\Support\Display;
use Illuminate\Support\Carbon;

/**
 * M36.05 Whom to remind first. Worked out here from the books alone, never by
 * an AI: how much, how old, a promise not kept, later than the days or more
 * than the credit the customer was given. Those who said a day that is still
 * to come, or were reminded a few days ago, wait below. Every place in the
 * list comes with its reasons in words. Added by hand (batch 15).
 */
final class DuesOrder
{
    /**
     * @return array{now: list<array<string, mixed>>, wait: list<array<string, mixed>>, totals: array{due: int, parties: int}}
     *                                                                                                                        a row: party_id, party_name, party_mobile, due, oldest, oldest_age, credit_days, limit, late, over, promise,
     *                                                                                                                        promise_state, reminded_days, opt_out, points, reasons, tone
     */
    public static function list(Business $business, ?string $today = null): array
    {
        $today ??= Carbon::now('Asia/Dhaka')->toDateString();
        $rows = DuesAge::list((string) $business->getKey(), $today)['rows'];
        $promises = DuesPromises::standing($business, $today);
        $reminded = self::reminded($business);
        $optOut = Party::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->where('sms_opt_out', true)->pluck('id')->flip();
        $most = max([1, ...array_column($rows, 'due')]);
        $out = ['now' => [], 'wait' => [], 'totals' => ['due' => array_sum(array_column($rows, 'due')), 'parties' => count($rows)]];

        foreach ($rows as $row) {
            $id = $row['party_id'];
            $row['promise'] = $promises[$id]['promise'] ?? null;
            $row['promise_state'] = $promises[$id]['state'] ?? null;
            $row['reminded_days'] = isset($reminded[$id]) ? (int) Carbon::parse($reminded[$id])->timezone('Asia/Dhaka')->startOfDay()->diffInDays(Carbon::parse($today, 'Asia/Dhaka')) : null;
            $row['opt_out'] = isset($optOut[$id]);
            $row['points'] = self::points($row, $most);
            $row['tone'] = self::tone($row);
            $wait = $row['promise_state'] === 'ahead' || ($row['reminded_days'] !== null && $row['reminded_days'] < (int) DuesAssistSettings::get('wait_days'));
            $row['reasons'] = self::reasons($row, $most);
            $out[$wait ? 'wait' : 'now'][] = $row;
        }

        foreach (['now', 'wait'] as $part) {
            usort($out[$part], fn ($a, $b) => [$b['points'], $b['due'], $a['party_name']] <=> [$a['points'], $a['due'], $b['party_name']]);
        }

        return $out;
    }

    /** One customer's row, or null when they owe nothing. */
    public static function of(Business $business, string $partyId): ?array
    {
        $list = self::list($business);

        return collect([...$list['now'], ...$list['wait']])->firstWhere('party_id', $partyId);
    }

    /** Whole points; the same figures always give the same order. */
    public static function points(array $row, int $most): int
    {
        $points = (array) DuesAssistSettings::get('points');
        $full = max(1, (int) DuesAssistSettings::get('full_days'));

        return intdiv($row['due'] * (int) $points['amount'], $most)
            + intdiv(min($full, (int) $row['oldest_age']) * (int) $points['age'], $full)
            + ($row['promise_state'] === 'broken' ? (int) $points['broken'] : 0)
            + ($row['late'] ? (int) $points['late'] : 0)
            + ($row['over'] ? (int) $points['over'] : 0);
    }

    public static function tone(array $row): string
    {
        $days = (array) DuesAssistSettings::get('tone_days');

        return match (true) {
            $row['promise_state'] === 'broken' || (int) $row['oldest_age'] >= (int) $days['firm'] => 'firm',
            (int) $row['oldest_age'] >= (int) $days['plain'] => 'plain',
            default => 'soft',
        };
    }

    /** @return list<string> */
    private static function reasons(array $row, int $most): array
    {
        $say = fn (string $key, array $values = []) => (string) __('dues_assist.reasons.'.$key, $values);
        $n = fn (?int $v) => Display::number((int) $v);

        return array_values(array_filter([
            $row['promise_state'] === 'broken' ? $say('broken', ['date' => Display::date($row['promise']->promised_on)]) : null,
            $row['promise_state'] === 'ahead' ? $say($row['promise']->exists ? 'ahead' : 'collect', ['date' => Display::date($row['promise']->promised_on)]) : null,
            $say('age', ['days' => $n($row['oldest_age'])]),
            $row['late'] ? $say('late', ['days' => $n($row['credit_days'])]) : null,
            $row['over'] ? $say('over', ['limit' => Money::show((int) $row['limit'])]) : null,
            $row['due'] === $most ? $say('most') : null,
            match (true) {
                $row['reminded_days'] === null => $say('never'),
                $row['reminded_days'] === 0 => $say('today'),
                default => $say('reminded', ['days' => $n($row['reminded_days'])]),
            },
        ]));
    }

    /** The last time an SMS about dues went to each customer. @return array<string, string> */
    private static function reminded(Business $business): array
    {
        return PartyReminderLog::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->whereIn('kind', ['dues_reminder', 'manual'])
            ->where('status', PartyReminderLog::SENT)->groupBy('party_id')->selectRaw('party_id, max(created_at) as at')->pluck('at', 'party_id')->all();
    }
}
