<?php

namespace App\Modules\EduMessages\Support;

use App\Models\Business;
use App\Modules\EduStudents\Support\Houses;
use App\Support\Audit\Audit;
use App\Support\Display;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * M73.03 What a school or a coaching centre switched on for SMS to guardians,
 * kept as businesses.settings "edu_messages" by house. Every SMS costs the
 * institution, so all three switches are off at the start. Fixed limits are
 * config('hisabdali.edu_messages'). Added by hand (batch 43).
 */
final class MessageSettings
{
    private const START = [
        // SMS on dues can be sent by hand; by itself once a month on this day; an SMS with every receipt.
        'dues' => false, 'monthly' => false, 'day' => 10, 'receipt' => false,
        // A few words of the institution at the end of an SMS on dues.
        'words' => null,
        // Since when receipts go out by themselves: older ones do not.
        'since' => null,
        // Batch 44 (M74.03, only a coaching centre): SMS to the guardian of who was not in a lesson, by hand; by itself a while after the attendance was saved, for attendance saved since then.
        'absent' => false, 'absent_self' => false, 'absent_since' => null,
        // Batch 44 (M75.04, only a tutor): by itself on the fee date of a place, and once more after this many days (0 = not again).
        'remind' => false, 'again' => 0,
    ];

    /** Batch 44: what only a coaching centre or a tutor has. */
    private const NOT_SCHOOL = ['absent', 'absent_self', 'absent_since', 'remind', 'again'];

    private const FIXED = [
        // SMS in one go, guardians on one page, the hours in which SMS go, days on which the monthly one still tries.
        'sms_max' => 300, 'list_max' => 300, 'sms_hours' => [9, 20], 'tries' => 3,
        'words_max' => 100, 'without_max' => 100, 'children' => 4, 'last' => 5,
    ];

    /** @return array{dues: bool, monthly: bool, day: int, receipt: bool, words: ?string, since: ?string, absent: bool, absent_self: bool, absent_since: ?string, remind: bool, again: int} */
    public static function of(Business $business, string $house): array
    {
        $saved = ((array) (($business->settings ?? [])['edu_messages'] ?? []))[$house] ?? [];

        // A school has neither attendance by lesson nor fee dates by place.
        $start = $house === Houses::SCHOOL ? array_diff_key(self::START, array_flip(self::NOT_SCHOOL)) : self::START;

        return array_replace($start, array_intersect_key((array) $saved, $start));
    }

    /** A fixed limit. */
    public static function get(string $key): mixed
    {
        return config('hisabdali.edu_messages.'.$key, self::FIXED[$key] ?? null);
    }

    public static function today(): string
    {
        return CarbonImmutable::now('Asia/Dhaka')->toDateString();
    }

    /** @param array<string, mixed> $values */
    public static function save(Business $business, string $house, array $values): void
    {
        Houses::get($house);

        DB::transaction(function () use ($business, $house, $values) {
            $row = Business::query()->whereKey($business->getKey())->lockForUpdate()->firstOrFail();
            $old = self::of($row, $house);
            $all = (array) (($row->settings ?? [])['edu_messages'] ?? []);
            $all[$house] = array_replace($old, array_intersect_key($values, self::START));
            $all[$house]['since'] = $all[$house]['receipt'] ? ($old['receipt'] ? $old['since'] : now()->toIso8601String()) : null;
            $all[$house]['absent_since'] = ($all[$house]['absent_self'] ?? false) ? ($old['absent_self'] ? $old['absent_since'] : now()->toIso8601String()) : null;
            $row->forceFill(['settings' => ['edu_messages' => $all] + (array) ($row->settings ?? [])])->save();
            $business->setRawAttributes($row->getAttributes(), true);
            $changes = Audit::compare(array_diff_key($old, ['since' => 1, 'absent_since' => 1]), array_diff_key(self::of($row, $house), ['since' => 1, 'absent_since' => 1]));

            if ($changes !== []) {
                Audit::record(Houses::key($house, 'message.settings'), $row, summary: __('edu_messages.audit.settings', ['count' => Display::number(count($changes))], 'bn'), changes: $changes, business: $row);
            }
        });
    }
}
