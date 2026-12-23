<?php

namespace App\Modules\ConProjects\Support;

use App\Models\Business;
use App\Support\Audit\Audit;
use App\Support\Display;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * M45 What a contractor sets for itself, kept as businesses.settings
 * "contractor" over the starting values of config('hisabdali.contractor.defaults'),
 * and the fixed limits that are config only (config('hisabdali.contractor')).
 *
 * The other parts of M45 (costs, materials, labour, bills) keep their keys
 * here too: put the starting value into config contractor.defaults, read
 * of($business)['key'], write save($business, ['key' => …]) after your own
 * request has checked it. Keys without a starting value are not kept.
 *
 * Added by hand (batch 28).
 */
final class ProjectSettings
{
    /**
     * own_sites (a member sees only the sites he or she looks after; the owner all), progress_warn (points the cost may be
     * ahead of the work before the page says so), and the keys of the other parts.
     *
     * @return array<string, mixed>
     */
    public static function defaults(): array
    {
        return array_replace(['own_sites' => false, 'progress_warn' => 10], (array) config('hisabdali.contractor.defaults'));
    }

    /** @return array<string, mixed> */
    public static function of(Business $business): array
    {
        $start = self::defaults();

        return array_replace($start, array_intersect_key((array) (($business->settings ?? [])['contractor'] ?? []), $start));
    }

    /** A fixed limit or list. */
    public static function get(string $key): mixed
    {
        return config('hisabdali.contractor.'.$key);
    }

    public static function today(): string
    {
        return CarbonImmutable::now('Asia/Dhaka')->toDateString();
    }

    /** Only keys with a starting value are taken; the rest of the settings stays. @param array<string, mixed> $values */
    public static function save(Business $business, array $values): void
    {
        DB::transaction(function () use ($business, $values) {
            $row = Business::query()->whereKey($business->getKey())->lockForUpdate()->firstOrFail();
            $old = self::of($row);
            $given = array_intersect_key($values, $old);

            if ($given === []) {
                return;
            }

            $saved = array_replace((array) (($row->settings ?? [])['contractor'] ?? []), $given);
            $row->forceFill(['settings' => ['contractor' => $saved] + (array) ($row->settings ?? [])])->save();
            $business->setRawAttributes($row->getAttributes(), true);
            $flat = fn (array $s) => array_map(fn ($v) => is_array($v) ? json_encode($v, JSON_UNESCAPED_UNICODE) : $v, $s);
            $changes = Audit::compare($flat($old), $flat(self::of($row)));

            if ($changes !== []) {
                Audit::record('service.contractor.settings.updated', $row, summary: __('con_projects.audit.settings', ['count' => Display::number(count($changes))], 'bn'), changes: $changes, business: $row);
            }
        });
    }
}
