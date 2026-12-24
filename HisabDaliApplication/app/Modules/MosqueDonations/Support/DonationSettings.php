<?php

namespace App\Modules\MosqueDonations\Support;

use App\Models\Business;
use App\Modules\CommunityPeople\Support\CommunitySettings;
use App\Support\Audit\Audit;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * M48.02 The mosque's own names of its boxes, kept as businesses.settings
 * "mosque_donations", and fixed limits (config hisabdali.mosque_donations).
 * Added by hand (batch 30).
 */
final class DonationSettings
{
    private const FIXED = [
        'per_page' => 50,
        // People on one collecting sheet; more follow on the next page.
        'sheet_max' => 100,
        // Names offered in one list; more are found by searching.
        'pick_max' => 300,
        'boxes_max' => 20,
        // Fewer names than this under a counted box is asked back once.
        'counters_wanted' => 2,
        'counters_max' => 4,
        'papers' => ['thermal80', 'a5'],
    ];

    public static function get(string $key): mixed
    {
        return config('hisabdali.mosque_donations.'.$key, self::FIXED[$key] ?? null);
    }

    public static function today(): string
    {
        return CommunitySettings::today();
    }

    /** Friday of today, or the last one before it. */
    public static function lastFriday(): string
    {
        $today = CarbonImmutable::parse(self::today());

        return $today->subDays(($today->dayOfWeek + 2) % 7)->toDateString();
    }

    /** @return list<string> */
    public static function boxes(Business $business): array
    {
        return array_values(array_filter((array) ((($business->settings ?? [])['mosque_donations'] ?? [])['boxes'] ?? []), 'is_string'));
    }

    /** @param list<string> $names */
    public static function saveBoxes(Business $business, array $names): void
    {
        DB::transaction(function () use ($business, $names) {
            $row = Business::query()->whereKey($business->getKey())->lockForUpdate()->firstOrFail();
            $old = self::boxes($row);

            if ($old === $names) {
                return;
            }

            $row->forceFill(['settings' => ['mosque_donations' => ['boxes' => $names]] + (array) ($row->settings ?? [])])->save();
            $business->setRawAttributes($row->getAttributes(), true);
            Audit::record('community.mosque.donation.boxes', $row, summary: __('mosque_donations.audit.boxes', [], 'bn'), changes: Audit::compare(['boxes' => implode(', ', $old)], ['boxes' => implode(', ', $names)]), business: $row);
        });
    }
}
