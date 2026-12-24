<?php

namespace App\Modules\ClubYear\Support;

use App\Models\Business;
use App\Modules\ClubPeople\Support\ClubException;
use App\Modules\ClubYear\Models\ClubYear;
use App\Modules\CommunityPeople\Models\CommunityPerson;
use App\Modules\YearClose\Support\YearBooks;
use App\Support\Audit\Audit;
use Closure;
use Illuminate\Support\Facades\DB;

/**
 * M51.05 The only writer of club_years: the words of a year, "final" (words
 * and figures are frozen, with who and when) and open again with a reason. A
 * draft has no figures of its own: it follows the books. The change log says
 * which year and which boxes, never a sum or a word. Added by hand (batch 32).
 */
final class YearReports
{
    private const WORDS = ['registration', 'did', 'plans', 'thanks'];

    public static function of(Business $business, string $startsOn): ?ClubYear
    {
        return ClubYear::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->where('starts_on', $startsOn)->first();
    }

    /**
     * @param  array{name: string, starts_on: string, ends_on: string}  $year
     * @param  array<string, mixed>  $data  registration, did, plans, thanks, decisions (ids), show_names
     *
     * @throws ClubException final
     */
    public static function save(Business $business, array $year, array $data, string $userId): ClubYear
    {
        return self::under($business, $year, function (ClubYear $row) use ($business, $year, $data, $userId) {
            $row->isFinal() && throw self::no('final');
            $known = YearFigures::decisions($business, $year['starts_on'], $year['ends_on'])->modelKeys();
            $new = ! $row->exists;
            $row->forceFill(array_map(fn (string $k) => filled($data[$k] ?? null) ? $data[$k] : null, array_combine(self::WORDS, self::WORDS)) + ['decisions' => array_values(array_intersect($known, (array) ($data['decisions'] ?? []))), 'show_names' => (bool) ($data['show_names'] ?? false)]);
            $touched = array_values(array_intersect(array_keys($row->getDirty()), [...self::WORDS, 'decisions', 'show_names']));
            $new && $row->created_by = $userId;
            $row->save();
            ($new || $touched !== []) && self::log('saved', $row, ['fields' => $touched]);

            return $row;
        });
    }

    /** The committee is done with it: words and figures stay as they are now. Pressed twice it is done once. @param array{name: string, starts_on: string, ends_on: string} $year @throws ClubException not_over */
    public static function finish(Business $business, array $year, string $userId): ClubYear
    {
        return self::under($business, $year, function (ClubYear $row) use ($business, $year, $userId) {
            if ($row->isFinal()) {
                return $row;
            }

            $year['ends_on'] < YearBooks::today() || throw self::no('not_over');
            $row->exists || $row->created_by = $userId;
            $row->forceFill(['state' => ClubYear::FINAL, 'figures' => self::figures($business, $year, $row), 'final_by' => $userId, 'final_at' => now()])->save();
            self::log('final', $row);

            return $row;
        });
    }

    /** @param array{name: string, starts_on: string, ends_on: string} $year @throws ClubException reason, not_final */
    public static function reopen(Business $business, array $year, string $reason): ClubYear
    {
        return self::under($business, $year, function (ClubYear $row) use ($reason) {
            $row->isFinal() || throw self::no('not_final');
            mb_strlen(trim($reason)) >= 5 || throw self::no('reason', 'reason');
            $row->forceFill(['state' => ClubYear::DRAFT, 'figures' => null, 'final_by' => null, 'final_at' => null])->save();
            self::log('reopened', $row, ['reason' => mb_substr(trim($reason), 0, 250)]);

            return $row;
        });
    }

    /** What the report shows: the frozen figures, or those of the books now. @param array{name: string, starts_on: string, ends_on: string} $year @return array<string, mixed> */
    public static function figures(Business $business, array $year, ?ClubYear $row): array
    {
        return $row?->isFinal() ? (array) $row->figures : YearFigures::read($business, $year, (array) $row?->decisions, (bool) $row?->show_names);
    }

    /** The books moved away from a final report. They are read again only when something was written up to its last day since. */
    public static function stale(Business $business, ClubYear $row): bool
    {
        if (! $row->isFinal()) {
            return false;
        }

        // Some minutes are laid on: a voucher may have been on its way.
        $since = $row->final_at->copy()->subMinutes(10);
        $wrote = DB::table('ledger_entries')->where('business_id', $business->getKey())->where('entry_date', '<=', $row->ends_on->toDateString())->where('posted_at', '>=', $since)->exists();
        $year = ['name' => $row->auditLabel(), 'starts_on' => $row->starts_on->toDateString(), 'ends_on' => $row->ends_on->toDateString()];

        return $wrote && ! YearFigures::same((array) $row->figures, YearFigures::read($business, $year));
    }

    /** Names of givers who agree to be named, asked now and not when the report was made. @param array<string, mixed> $figures @return list<string> */
    public static function named(Business $business, array $figures): array
    {
        $ids = (array) ($figures['givers'] ?? []);

        return $ids === [] ? [] : CommunityPerson::query()->withoutGlobalScope('business')->where('community_people.business_id', $business->getKey())->whereIn('party_id', $ids)->where('show_name', true)->where('nameless', false)
            ->join('parties as p', 'p.id', '=', 'community_people.party_id')->orderBy('p.name')->pluck('p.name')->all();
    }

    /** The owner's account is deleted and the club closed with it: words, committee and givers go from every report; the sums stay. */
    public static function forget(string $userId): void
    {
        DB::table('club_years')->whereIn('business_id', DB::table('businesses')->where('owner_id', $userId)->where('status', 'closed')->select('id'))
            ->update(['registration' => null, 'did' => null, 'plans' => null, 'thanks' => null, 'decisions' => null, 'show_names' => false, 'figures' => DB::raw("figures - 'committees' - 'givers' - 'meetings' - 'things'"), 'updated_at' => now()]);
    }

    /** One writer at a time for the report of a year. @param array{name: string, starts_on: string, ends_on: string} $year @param Closure(ClubYear): ClubYear $do */
    private static function under(Business $business, array $year, Closure $do): ClubYear
    {
        return DB::transaction(function () use ($business, $year, $do) {
            DB::select('select pg_advisory_xact_lock(hashtext(?))', ['club.year:'.$business->getKey().':'.$year['starts_on']]);
            $row = ClubYear::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->where('starts_on', $year['starts_on'])->lockForUpdate()->first();

            return $do($row ?? (new ClubYear)->forceFill(['business_id' => $business->getKey(), 'starts_on' => $year['starts_on'], 'ends_on' => $year['ends_on']]));
        });
    }

    /** @param array<string, mixed> $meta */
    private static function log(string $what, ClubYear $row, array $meta = []): void
    {
        Audit::record('community.club.report.'.$what, $row, summary: __('club_years.audit.'.$what, ['year' => $row->label()], 'bn'), meta: $meta, business: (string) $row->business_id);
    }

    private static function no(string $reason, string $field = 'form'): ClubException
    {
        return new ClubException($reason, [], $field, 'club_years');
    }
}
