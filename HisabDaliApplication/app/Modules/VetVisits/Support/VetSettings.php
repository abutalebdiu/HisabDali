<?php

namespace App\Modules\VetVisits\Support;

use App\Models\Business;
use App\Support\Audit\Audit;
use App\Support\Display;
use Illuminate\Support\Facades\DB;

/** M78.02 What a vet clinic sets for its visits, kept as businesses.settings "vet", and the fixed limits (config('hisabdali.vet')). Added by hand (batch 45). */
final class VetSettings
{
    private const START = [
        // Who treats, as it stands on the paper for the owner of the animal; the registration number only if the clinic writes it.
        'vet_name' => '', 'vet_reg' => '',
        // One or two lines of the clinic's own under the paper (hours, a telephone).
        'paper_words' => '',
        // Rows of the product list (type service) a visit is billed with (VisitItems).
        'items' => [],
    ];

    private const FIXED = [
        'animals_max' => 20, 'medicines_max' => 12, 'work_max' => 10, 'goods_max' => 12, 'again_days_max' => 90, 'withhold_max' => 365, 'km_max' => 500, 'medicine_days_max' => 365,
        // Days ahead a visit can be booked for, and back it can still be written for.
        'ahead_days' => 365, 'back_days' => 60, 'coming_days' => 60, 'per_page' => 30, 'text_max' => 2000,
    ];

    /** Kept, but no choice of a person: not in the change log. */
    private const QUIET = ['items'];

    public static function get(string $key): mixed
    {
        return config('hisabdali.vet.'.$key, self::FIXED[$key] ?? null);
    }

    /** @return array{vet_name: string, vet_reg: string, paper_words: string, items: array<string, string>} */
    public static function of(Business $business): array
    {
        return array_replace(self::START, array_intersect_key((array) (($business->settings ?? [])['vet'] ?? []), self::START));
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

            $saved = array_replace((array) (($row->settings ?? [])['vet'] ?? []), $given);
            $row->forceFill(['settings' => ['vet' => $saved] + (array) ($row->settings ?? [])])->save();
            $business->setRawAttributes($row->getAttributes(), true);
            $loud = fn (array $s) => array_diff_key($s, array_flip(self::QUIET));
            $changes = Audit::compare($loud($old), $loud(self::of($row)));

            if ($changes !== []) {
                Audit::record('health.vet.settings', $row, summary: __('vet_visits.audit.settings', ['count' => Display::number(count($changes))], 'bn'), changes: $changes, business: $row);
            }
        });
    }
}
