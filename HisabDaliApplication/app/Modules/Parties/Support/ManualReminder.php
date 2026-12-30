<?php

namespace App\Modules\Parties\Support;

use App\Models\Business;
use App\Modules\Parties\Models\Party;
use App\Modules\Sms\Support\BusinessSms;

/**
 * M10.05 "Send now" from the party list (SRS R1 Part 7 §7.1 party_ids[],
 * template_key, cost_seen): work out who can get the SMS, what each text
 * is and what it costs (MSG-M10.05-03), then send. Parties that fail a
 * rule (no mobile, said no to SMS, nothing owed, archived) are listed and
 * skipped, not refused.
 */
final class ManualReminder
{
    public const TEMPLATES = ['dues_reminder', 'statement'];

    /**
     * @param  list<string>  $partyIds
     * @return array{ready: list<array{party: Party, due: int, body: string, oldest: ?string}>, skipped: list<array{name: string, reason: string}>, preview: array{count: int, segments: int, balance: int, enough: bool, no_sms: bool}}
     */
    public static function prepare(Business $business, array $partyIds, string $template): array
    {
        $businessId = (string) $business->getKey();
        $partyIds = array_values(array_unique(array_map('strval', $partyIds)));
        $parties = Party::withoutGlobalScope('business')->where('business_id', $businessId)->whereIn('id', $partyIds)->get()->keyBy(fn ($p) => (string) $p->id);
        $dues = PartyBalances::receivables($businessId, $partyIds);
        $oldest = DuesAge::oldestByParty($businessId, now('Asia/Dhaka')->toDateString());
        $ready = [];
        $skipped = [];

        foreach ($partyIds as $id) {
            $party = $parties->get($id);
            $due = (int) ($dues[$id] ?? 0);

            $reason = match (true) {
                $party === null || $party->status !== Party::ACTIVE => 'not_active',
                ! $party->mobile => 'no_mobile',
                (bool) $party->sms_opt_out => 'opt_out',
                $due <= 0 => 'no_due',
                default => null,
            };

            if ($reason !== null) {
                $skipped[] = ['name' => (string) ($party?->name ?? '—'), 'reason' => __('parties.reminder.skip.'.$reason, ['name' => (string) ($party?->name ?? '—')])];

                continue;
            }

            $ready[] = [
                'party' => $party,
                'due' => $due,
                'body' => $template === 'statement' ? StatementLinks::sample($business, $due, now('Asia/Dhaka')) : PartySms::reminderText($business, $due),
                'oldest' => $oldest[$id]['oldest'] ?? null,
            ];
        }

        return ['ready' => $ready, 'skipped' => $skipped, 'preview' => self::preview($business, $ready)];
    }

    /**
     * Send the prepared texts, oldest due first. Returns how many went and how many did not.
     *
     * @return array{sent: int, not_sent: int}
     */
    public static function send(Business $business, array $ready, string $template, ?string $userId): array
    {
        usort($ready, fn ($a, $b) => [$a['oldest'] ?? '9999-12-31', -$a['due']] <=> [$b['oldest'] ?? '9999-12-31', -$b['due']]);
        $out = ['sent' => 0, 'not_sent' => 0];

        foreach ($ready as $row) {
            // Batch 50: a statement may carry a link, one for each party, made only now.
            $log = $template === 'statement'
                ? StatementLinks::send($business, $row['party'], $row['due'], now('Asia/Dhaka'), 'manual', $userId, $row['oldest'])
                : PartySms::deliver($business, $row['party'], $row['body'], 'manual', 'dues_reminder', null, $userId, $row['due'], $row['oldest']);
            $log->wentOut() ? $out['sent']++ : $out['not_sent']++;
        }

        return $out;
    }

    /** @return array{count: int, segments: int, balance: int, enough: bool, no_sms: bool} */
    private static function preview(Business $business, array $ready): array
    {
        if (! PartySms::available()) {
            return ['count' => count($ready), 'segments' => 0, 'balance' => 0, 'enough' => false, 'no_sms' => true];
        }

        $preview = BusinessSms::preview($business, array_map(fn ($r) => [(string) $r['party']->mobile, $r['body']], $ready));

        return [
            'count' => (int) ($preview['count'] ?? count($ready)),
            'segments' => (int) ($preview['segments'] ?? 0),
            'balance' => (int) ($preview['balance'] ?? 0),
            'enough' => (bool) ($preview['enough'] ?? false),
            'no_sms' => false,
        ];
    }
}
