<?php

namespace App\Modules\Documents\Support;

use App\Models\Business;
use App\Models\Document;
use App\Support\Access\Access;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Database\Eloquent\Builder;

/**
 * M34.04 The papers whose end date matters: what the expiry page, its
 * counts, the export and the dashboard card count, so they always agree.
 * Added by hand (batch 11).
 *
 * Counted: active papers (no photos, one row per paper, not its further
 * pages) that were not renewed, not switched to "don't remind", and whose
 * record is still in use (openOwners). States:
 *  - ended:   the last valid day has passed;
 *  - N:       ends within N days, today included (7, 30, 60, 90);
 *  - no_date: the type has an end date but none was given;
 *  - muted:   "don't remind" (the only state that shows those);
 *  - all:     every paper with an end date;
 *  - '' (the page's first view): ended, or ends within the longest N.
 */
final class ExpiryList
{
    public const ENDED = 'ended';

    public const NO_DATE = 'no_date';

    public const MUTED = 'muted';

    public const ALL = 'all';

    /** Papers of the business the person may see, before any state. @param  (Closure(string): bool)|null  $holds  null = the signed-in person */
    public static function visible(Business $business, ?Closure $holds = null): Builder
    {
        $id = (string) $business->getKey();
        $query = Document::query()->withoutGlobalScope('business')->where('documents.business_id', $id)
            ->current()->whereNull('page_of_id')->where('kind', '!=', Document::PHOTO);

        DocumentVisibility::limit($query, $holds ?? fn (string $key) => Access::allows($key), $id);
        DocumentVisibility::openOwners($query, $id);
        LicencePapers::withoutReplaced($query, $id);

        return $query;
    }

    public static function state(Builder $query, string $state, ?string $today = null): Builder
    {
        $today ??= DocumentSettings::today();

        if ($state === self::MUTED) {
            return $query->where('expiry_watch', false);
        }

        $query->where('expiry_watch', true);

        return match (true) {
            $state === self::ENDED => $query->whereNotNull('expires_on')->where('expires_on', '<', $today),
            $state === self::NO_DATE => $query->whereNull('expires_on')->whereIn('kind', DocumentTypes::expiring() ?: ['-']),
            $state === self::ALL => $query->whereNotNull('expires_on'),
            ctype_digit($state) => $query->whereBetween('expires_on', [$today, self::plus($today, (int) $state)]),
            default => $query->whereNotNull('expires_on')->where('expires_on', '<=', self::plus($today, max(self::within()))),
        };
    }

    /** States of the page's filter, in order. @return list<string> */
    public static function states(): array
    {
        return ['', self::ENDED, ...array_map('strval', self::within()), self::NO_DATE, self::ALL, self::MUTED];
    }

    /** @return non-empty-list<int> */
    public static function within(): array
    {
        $days = array_reverse(ExpiryMath::clean((array) DocumentSettings::get('within_days')));

        return $days === [] ? [30] : $days;
    }

    /** Papers per state. @return array<string, int> */
    public static function counts(Builder $visible): array
    {
        $out = [];

        foreach (self::states() as $state) {
            $out[$state] = self::state(clone $visible, $state)->count();
        }

        return $out;
    }

    /** Soonest end first; without a date by name of the type. */
    public static function ordered(Builder $query): Builder
    {
        return $query->orderByRaw('documents.expires_on IS NULL')->orderBy('documents.expires_on')->orderBy('documents.kind')->orderBy('documents.id');
    }

    /** ended, soon, later or none: the colour of a paper's date. */
    public static function tone(Document $document): string
    {
        $left = $document->daysLeft();

        return match (true) {
            $left === null => 'none',
            $left < 0 => 'ended',
            $left <= (int) DocumentSettings::get('soon_days') => 'soon',
            default => 'later',
        };
    }

    private static function plus(string $today, int $days): string
    {
        return CarbonImmutable::parse($today)->addDays($days)->toDateString();
    }
}
