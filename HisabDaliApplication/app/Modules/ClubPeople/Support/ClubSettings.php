<?php

namespace App\Modules\ClubPeople\Support;

use App\Models\Business;
use App\Modules\CommunityPeople\Support\CommunitySettings;
use App\Support\Audit\Audit;
use Illuminate\Support\Facades\DB;

/**
 * M51.01, M51.02 What a club sets for itself (businesses.settings "club"): the
 * usual subscription and the usual admission fee, both empty at the start and
 * only proposed on the forms; and fixed limits and lists (config
 * hisabdali.club). Added by hand (batch 31).
 */
final class ClubSettings
{
    public const LIFE = 'life';

    public const OWN = 'own';

    /** Kinds of a member; OWN = in the club's own words. */
    public const KINDS = ['general', self::LIFE, 'donor', self::OWN];

    /** Who gives from abroad (Foreign Donations Regulation Act 2016, to be confirmed by a lawyer): also a Bangladeshi living there. */
    public const ABROAD = ['government', 'organisation', 'person', 'expatriate'];

    private const START = ['due_paisa' => null, 'due_freq' => 'monthly', 'fee_paisa' => null];

    private const FIXED = [
        'per_page' => 50,
        // Members on one collecting sheet; more follow on the next page.
        'sheet_max' => 100,
        // Names offered in one list; more are found by searching.
        'pick_max' => 300,
        // Days on which the parts of a grant are due.
        'parts_max' => 12,
        // So many days before it is due the report to a donor stands on top of the page.
        'report_days' => 30,
        // The registration has to be renewed so many months before its end (Act of 2016, to be confirmed).
        'renew_months' => 6,
        'papers' => ['thermal80', 'a5'],
        'home' => ['বাংলাদেশ', 'bangladesh', 'bd', 'bangla desh'],
    ];

    /** @return array{due_paisa: ?int, due_freq: string, fee_paisa: ?int} */
    public static function of(Business $business): array
    {
        return array_replace(self::START, array_intersect_key((array) (($business->settings ?? [])['club'] ?? []), self::START));
    }

    public static function get(string $key): mixed
    {
        return config('hisabdali.club.'.$key, self::FIXED[$key] ?? null);
    }

    public static function today(): string
    {
        return CommunitySettings::today();
    }

    /** Is this the name of the own country? */
    public static function isHome(string $country): bool
    {
        return in_array(trim((string) preg_replace('/[\s.]+/u', ' ', mb_strtolower($country))), (array) self::get('home'), true);
    }

    /** @param array<string, mixed> $values */
    public static function save(Business $business, array $values): void
    {
        DB::transaction(function () use ($business, $values) {
            $row = Business::query()->whereKey($business->getKey())->lockForUpdate()->firstOrFail();
            $old = self::of($row);
            $new = array_replace($old, array_intersect_key($values, self::START));

            if ($new === $old) {
                return;
            }

            $row->forceFill(['settings' => ['club' => $new] + (array) ($row->settings ?? [])])->save();
            $business->setRawAttributes($row->getAttributes(), true);
            Audit::record('community.club.settings.updated', $row, summary: __('club_people.audit.settings', [], 'bn'), changes: Audit::compare($old, $new), business: $row);
        });
    }
}
