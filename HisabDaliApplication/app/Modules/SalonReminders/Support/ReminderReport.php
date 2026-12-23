<?php

namespace App\Modules\SalonReminders\Support;

use App\Models\Business;
use App\Modules\SalonCustomers\Support\Seen;
use App\Modules\SalonReminders\Models\SalonReminder;
use App\Modules\SalonReminders\Models\SalonReminderRule;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * M42.06 A month of reminders: how many went by SMS and by a person, what
 * they used of the SMS, and how many of those customers were in the salon in
 * the 14 days after. A plain count: nobody knows whether they came because
 * of it. Added by hand (batch 26).
 */
final class ReminderReport
{
    /**
     * @return array{rows: list<array{kind: string, sms: int, hand: int, parts: int, back: int}>, sum: array{sms: int, hand: int, parts: int, back: int}, open: bool}
     */
    public static function of(Business $business, string $month): array
    {
        $from = CarbonImmutable::parse($month.'-01', 'Asia/Dhaka');
        $until = $from->endOfMonth();
        $days = (int) ReminderSettings::get('back_days');
        // A visit that was agreed counts when it took place; the others when the customer was there in the days after.
        $booking = "'".implode("','", SalonReminder::BOOKING_KINDS)."'";
        $seen = Seen::visits($business);
        $rows = DB::table('salon_reminders as r')->leftJoin('sms_messages as m', 'm.id', '=', 'r.sms_message_id')->leftJoin('appointments as a', 'a.id', '=', 'r.appointment_id')
            ->where('r.business_id', $business->getKey())->whereBetween('r.day', [$from->toDateString(), $until->toDateString()])->whereIn('r.state', [SalonReminder::SENT, SalonReminder::TOLD])
            ->groupBy('r.kind')
            ->selectRaw("r.kind, COUNT(*) FILTER (WHERE r.state = 'sent') as sms, COUNT(*) FILTER (WHERE r.state = 'told') as hand")
            ->selectRaw('COALESCE(SUM(m.segments) FILTER (WHERE m.charged AND m.refunded_at IS NULL), 0) as parts')
            ->selectRaw("COUNT(*) FILTER (WHERE CASE WHEN r.kind IN ({$booking}) THEN a.state = 'completed' ELSE EXISTS (SELECT 1 FROM ({$seen->toSql()}) v WHERE v.party_id = r.party_id AND v.day > r.day AND v.day <= r.day + {$days}) END) as back", $seen->getBindings())
            ->get()->keyBy('kind');
        $list = [];
        $sum = ['sms' => 0, 'hand' => 0, 'parts' => 0, 'back' => 0];

        foreach ([SalonReminderRule::DAY_BEFORE, SalonReminderRule::HOURS_BEFORE, SalonReminder::MOVED, SalonReminderRule::AFTER_SERVICE, SalonReminderRule::PACKAGE_ENDING, SalonReminderRule::CARD_ENDING, SalonReminderRule::NO_VISIT] as $kind) {
            if (($row = $rows->get($kind)) === null) {
                continue;
            }

            $one = ['sms' => (int) $row->sms, 'hand' => (int) $row->hand, 'parts' => (int) $row->parts, 'back' => (int) $row->back];
            $list[] = ['kind' => $kind] + $one;

            foreach ($one as $key => $count) {
                $sum[$key] += $count;
            }
        }

        // The 14 days after the last ones are not over yet.
        return ['rows' => $list, 'sum' => $sum, 'open' => $until->addDays($days)->gte(ReminderSettings::now()->startOfDay())];
    }
}
