<?php

namespace App\Modules\AuditLog\Support;

use App\Models\AuditLog;
use App\Modules\Operations\Support\OthersWork;
use App\Support\Access\Access;
use App\Support\Access\CurrentBusiness;
use App\Support\Access\Permissions;
use Illuminate\Database\Eloquent\Builder;

/**
 * The change log of a business has one key, yet its lines speak of things
 * that have keys of their own: whose wage was changed, whose dues were let
 * off. A line about a thing whose list the reader may not open says what was
 * done, not to whom, and cannot be searched for. The owner reads all.
 * The area is the event without its last part: commerce.bakery.wage.paid is
 * hidden from who has no commerce.bakery.wage.view. An event with more parts
 * (agri.livestock.milk.customer.created) goes by the longest key that fits.
 * Added by hand (batch 51).
 */
final class AuditVeil
{
    /** Events of pay whose area has no key of its own name. */
    private const LIKE = ['hr.payroll' => 'hr.salary.view', 'hr.bonus' => 'hr.salary.view', 'hr.payslip' => 'hr.salary.view',
        'service.garage.mechanic' => 'service.garage.wage.view'];

    /** Every area that has a key, and whether it is shut for the reader. Empty for the owner. @return array<string, bool> */
    private static function areas(): array
    {
        if (CurrentBusiness::membership()?->isOwner() ?? true) {
            return [];
        }

        $areas = [];
        foreach (array_keys(Permissions::all()) as $key) {
            str_ends_with($key, '.view') && $areas[substr($key, 0, -5)] = ! Access::allows($key);
        }

        return array_map(fn (string $key) => ! Access::allows($key), self::LIKE) + $areas;
    }

    /** @param array<string, bool> $areas */
    private static function shut(array $areas, string $event): bool
    {
        while (($dot = strrpos($event, '.')) !== false) {
            $event = substr($event, 0, $dot);
            if (isset($areas[$event])) {
                return $areas[$event];
            }
        }

        return false;
    }

    /** @param Builder<AuditLog> $query @return Builder<AuditLog> a search does not find what would be shown without its words */
    public static function search(Builder $query, string $words): Builder
    {
        if ($words === '') {
            return $query;
        }
        $areas = self::areas();
        $names = OthersWork::names();
        $shut = $areas === [] ? [] : AuditLog::query()->where('business_id', CurrentBusiness::id())->distinct()->pluck('event')->filter(fn ($event) => self::shut($areas, (string) $event))->values()->all();

        return $query->when($shut !== [], fn (Builder $q) => $q->whereNotIn('event', $shut))
            ->when($names !== [], fn (Builder $q) => $q->where(function (Builder $w) use ($names) {
                foreach ($names as $name) {
                    $w->whereRaw('position(? in coalesce(summary, \'\')) = 0', [$name])->whereRaw('position(? in coalesce(subject_label, \'\')) = 0', [$name]);
                }
            }));
    }

    /** @param iterable<AuditLog> $logs only the models in hand change */
    public static function draw(iterable $logs): void
    {
        $areas = self::areas();
        $names = OthersWork::names() !== [];

        foreach ($logs as $log) {
            if (self::shut($areas, (string) $log->event)) {
                $log->setAttribute('summary', __('payroll.hidden_person'));
                $log->setAttribute('subject_label', null);
                $log->setAttribute('changes', []);
                $log->setAttribute('meta', []);
            } elseif ($names) {
                $log->setAttribute('summary', OthersWork::clean($log->summary));
                $log->setAttribute('subject_label', OthersWork::clean($log->subject_label));
                $log->setAttribute('changes', self::deep($log->changes));
                $log->setAttribute('meta', self::deep($log->meta));
            }
        }
    }

    private static function deep(mixed $value): mixed
    {
        return is_array($value) ? array_map(self::deep(...), $value) : (is_string($value) ? OthersWork::clean($value) : $value);
    }
}
