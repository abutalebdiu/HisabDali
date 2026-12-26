<?php

namespace App\Modules\Parties\Support;

use App\Models\Business;
use App\Modules\Parties\Models\Party;
use App\Modules\Parties\Models\PartyReminderLog;
use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;

/**
 * M10.05 The dues-reminder job (SRS R1 Part 7 §7.1, BR-M10.05-01 to -04).
 * Runs once a day (routes/console.php) for every active business whose
 * owner switched dues_reminder on:
 *
 *  - mode day_of_month: on that day of the month; mode aged: every day,
 *    for dues whose oldest unpaid part is at least min_age_days old;
 *  - only customers who owe at least min_amount on 1100 now, with a
 *    mobile, not opted out, and not reminded in the last repeat_days;
 *  - oldest due first, so when the SMS balance runs short the oldest dues
 *    get the SMS and the rest go to the in-app list (logged no_balance);
 *  - any hour of the day (BR-M10.05-02: no quiet hours).
 *
 * On the last day of the month it also sends the month-end statement
 * (monthly_statement) to every customer who owes, once a month.
 */
final class DuesReminder
{
    /**
     * @return array{businesses: int, sent: int, not_sent: int}
     */
    public static function run(?CarbonInterface $now = null): array
    {
        $now = Carbon::instance($now ?? now())->setTimezone('Asia/Dhaka');
        $summary = ['businesses' => 0, 'sent' => 0, 'not_sent' => 0];

        Business::query()->where('status', 'active')->whereNotNull('settings')->orderBy('id')
            ->each(function (Business $business) use ($now, &$summary) {
                $done = self::forBusiness($business, $now);
                if ($done !== null) {
                    $summary['businesses']++;
                    $summary['sent'] += $done['sent'];
                    $summary['not_sent'] += $done['not_sent'];
                }
            });

        return $summary;
    }

    /**
     * One business's run. Null when nothing was due for it today.
     *
     * @return array{sent: int, not_sent: int}|null
     */
    public static function forBusiness(Business $business, CarbonInterface $now): ?array
    {
        $reminder = PartiesSettings::reminder($business);
        $statement = PartiesSettings::statement($business);
        $isMonthEnd = $now->isSameDay($now->copy()->endOfMonth());
        $remindToday = $reminder['enabled'] && ($reminder['mode'] === 'aged' || $now->day === $reminder['day_of_month']);

        if (! $remindToday && ! ($statement['enabled'] && $isMonthEnd)) {
            return null;
        }

        $out = ['sent' => 0, 'not_sent' => 0];
        $today = $now->toDateString();
        $dues = DuesAge::oldestByParty((string) $business->getKey(), $today);

        if ($remindToday) {
            foreach (self::candidates($business, $dues, $reminder, $now) as [$party, $due, $oldest]) {
                $log = PartySms::deliver($business, $party, PartySms::reminderText($business, $due), 'dues_reminder', 'dues_reminder', null, null, $due, $oldest);
                $log->wentOut() ? $out['sent']++ : $out['not_sent']++;
            }
        }

        if ($statement['enabled'] && $isMonthEnd) {
            foreach (self::monthEndParties($business, $dues, $now) as [$party, $due, $oldest]) {
                $log = PartySms::deliver($business, $party, PartySms::monthlyText($business, $due, $now), 'monthly_statement', 'statement', null, null, $due, $oldest);
                $log->wentOut() ? $out['sent']++ : $out['not_sent']++;
            }
        }

        return $out;
    }

    /**
     * Parties to remind today, oldest due first: [party, due paisa, oldest date].
     *
     * @return list<array{0: Party, 1: int, 2: ?string}>
     */
    public static function candidates(Business $business, array $dues, array $reminder, CarbonInterface $now): array
    {
        $minPaisa = (int) round($reminder['min_amount'] * 100);
        $since = $now->copy()->subDays(max(1, $reminder['repeat_days']))->startOfDay();
        $today = $now->toDateString();

        $dues = array_filter($dues, function ($d) use ($minPaisa, $reminder, $now) {
            if ($d['due'] < $minPaisa || $d['oldest'] === null) {
                return false;
            }

            return $reminder['mode'] !== 'aged'
                || Carbon::parse($d['oldest'])->diffInDays($now->copy()->startOfDay()) >= $reminder['min_age_days'];
        });

        // Batch 36 (M60.02): no SMS to a farmer whose collection day is still to come.
        $dues = $dues === [] ? [] : array_diff_key($dues, \App\Modules\FarmerCredits\Support\CollectDays::ahead($business, $today));

        if ($dues === []) {
            return [];
        }

        $parties = Party::withoutGlobalScope('business')->where('business_id', $business->getKey())
            ->where('status', Party::ACTIVE)->whereIn('id', array_keys($dues))->get()->keyBy(fn ($p) => (string) $p->id);

        // BR-M10.05-04: sent in the last repeat_days, or already tried today (a second run the same day).
        $recent = PartyReminderLog::withoutGlobalScope('business')->where('business_id', $business->getKey())
            ->whereIn('kind', ['dues_reminder', 'manual'])
            ->where(fn ($q) => $q->where(fn ($s) => $s->where('status', PartyReminderLog::SENT)->where('created_at', '>=', $since))
                ->orWhere('run_on', $today))
            ->pluck('party_id')->map(fn ($id) => (string) $id)->unique()->all();

        uasort($dues, fn ($a, $b) => [$a['oldest'], -$a['due']] <=> [$b['oldest'], -$b['due']]);

        $out = [];
        foreach ($dues as $partyId => $d) {
            $party = $parties->get((string) $partyId);
            if ($party === null || in_array((string) $partyId, $recent, true) || ! $party->mobile || $party->sms_opt_out) {
                continue;
            }
            $out[] = [$party, (int) $d['due'], $d['oldest']];
        }

        return $out;
    }

    /** @return list<array{0: Party, 1: int, 2: ?string}> customers who owe, not yet sent this month's statement */
    private static function monthEndParties(Business $business, array $dues, CarbonInterface $now): array
    {
        $dues = array_filter($dues, fn ($d) => $d['due'] > 0);

        if ($dues === []) {
            return [];
        }

        $done = PartyReminderLog::withoutGlobalScope('business')->where('business_id', $business->getKey())
            ->where('kind', 'monthly_statement')->where('run_on', '>=', $now->copy()->startOfMonth()->toDateString())
            ->pluck('party_id')->map(fn ($id) => (string) $id)->all();

        $parties = Party::withoutGlobalScope('business')->where('business_id', $business->getKey())
            ->where('status', Party::ACTIVE)->whereIn('id', array_keys($dues))->get()->keyBy(fn ($p) => (string) $p->id);

        uasort($dues, fn ($a, $b) => [$a['oldest'], -$a['due']] <=> [$b['oldest'], -$b['due']]);

        $out = [];
        foreach ($dues as $partyId => $d) {
            $party = $parties->get((string) $partyId);
            if ($party === null || in_array((string) $partyId, $done, true) || ! $party->mobile || $party->sms_opt_out) {
                continue;
            }
            $out[] = [$party, (int) $d['due'], $d['oldest']];
        }

        return $out;
    }

    /**
     * The in-app list (BR-M10.05-01): parties whose SMS did not go in the
     * last days, newest first, one row per party and kind.
     */
    public static function missed(Business $business, ?int $days = null)
    {
        $days ??= (int) PartiesSettings::get('sms.missed_list_days');

        return PartyReminderLog::withoutGlobalScope('business')->where('business_id', $business->getKey())
            ->whereIn('status', [PartyReminderLog::NO_BALANCE, PartyReminderLog::FAILED])
            ->where('created_at', '>=', now()->subDays($days))
            ->whereNotExists(function ($q) {
                // Left out once a later SMS of the same kind went to the party.
                $q->selectRaw('1')->from('party_reminder_logs AS later')
                    ->whereColumn('later.party_id', 'party_reminder_logs.party_id')
                    ->whereColumn('later.kind', 'party_reminder_logs.kind')
                    ->where('later.status', PartyReminderLog::SENT)
                    ->whereColumn('later.created_at', '>', 'party_reminder_logs.created_at');
            })
            ->with('party')->orderByDesc('created_at')->get()
            ->unique(fn ($l) => $l->party_id.'|'.$l->kind)->values();
    }
}
