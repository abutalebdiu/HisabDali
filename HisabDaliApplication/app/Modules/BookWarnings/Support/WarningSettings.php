<?php

namespace App\Modules\BookWarnings\Support;

use App\Models\Business;
use App\Modules\BookWarnings\Models\BookWarning;
use App\Support\Audit\Audit;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * M36.06 What a business wants to hear about and how strict
 * (/panel/book_warnings/settings), kept as businesses.settings
 * "book_warnings"; all numbers stand in config('hisabdali.book_warnings').
 * Added by hand (batch 24).
 */
final class WarningSettings
{
    public const LEVELS = ['loose', 'usual', 'strict'];

    /** @return array{expense: int, deposit: int, stock: int, cash: int, notice: int, level: string} */
    public static function of(Business $business): array
    {
        $start = (array) self::get('start');
        $saved = array_intersect_key((array) (($business->settings ?? [])['book_warnings'] ?? []), $start);
        $all = array_replace($start, $saved);
        $level = in_array($all['level'], self::LEVELS, true) ? $all['level'] : 'usual';

        return array_map('intval', array_diff_key($all, ['level' => 1])) + ['level' => $level];
    }

    public static function get(string $key): mixed
    {
        return config('hisabdali.book_warnings.'.$key);
    }

    /** The numbers of the level the business chose. @return array<string, int> */
    public static function numbers(Business $business): array
    {
        return array_map('intval', (array) self::get('levels.'.self::of($business)['level']));
    }

    /** Topics that are on: chosen by the business, and its module is on. @return list<string> */
    public static function topics(Business $business): array
    {
        $set = self::of($business);

        return array_values(array_filter(self::possible($business), fn (string $topic) => $set[$topic] === 1));
    }

    /** Topics this business can have at all. @return list<string> */
    public static function possible(Business $business): array
    {
        return array_values(array_filter(array_keys(BookWarning::KINDS), fn (string $topic) => WarningAccess::moduleOn($business, $topic)));
    }

    public static function today(): CarbonImmutable
    {
        return CarbonImmutable::now('Asia/Dhaka')->startOfDay();
    }

    /** @param array<string, mixed> $values */
    public static function save(Business $business, array $values): void
    {
        DB::transaction(function () use ($business, $values) {
            $row = Business::query()->whereKey($business->getKey())->lockForUpdate()->firstOrFail();
            $old = self::of($row);
            $new = array_replace($old, array_intersect_key($values, $old));
            $row->forceFill(['settings' => ['book_warnings' => $new] + (array) ($row->settings ?? [])])->save();
            $business->setRawAttributes($row->getAttributes(), true);

            if (($changes = Audit::compare($old, $new)) !== []) {
                Audit::record('core.report.warning.settings', $row, summary: __('book_warnings.audit.settings', [], 'bn'), changes: $changes, business: $row);
            }
        });
    }
}
