<?php

namespace App\Modules\Sync\Support;

use Illuminate\Database\Eloquent\Model;

/**
 * M25.04 / FR-ID-05 Record version for synced, edited records. Added by hand.
 *
 * Every edited record a phone can change carries `version` (integer, starts
 * at 1). An update says which version it started from (`base_version`);
 * when that is not the current version, ConflictRule decides (BR-M25.04-02).
 * Posted entries (vouchers, stock movements, ledger entries) are never
 * edited, so they need no version.
 *
 *     class Party extends Model
 *     {
 *         use HasSyncVersion;
 *         // optional: fields whose change does not make a new version
 *         protected array $syncVersionIgnore = ['last_reminded_at'];
 *     }
 *
 *     $party->syncVersion();            // 4
 *     $party->update([...]);            // → 5, by itself
 *
 * Rules:
 *  - a new record starts at version 1;
 *  - any save that changes a column (other than updated_at and the ignored
 *    fields) adds 1, once per save;
 *  - a caller that sets `version` itself (LotService, PettyBoxes do) keeps
 *    its value: nothing is added twice;
 *  - a change kept in another table (a party's roles) does not touch this
 *    row; its writer calls touchSyncVersion() on the parent.
 *
 * The table needs the column: migration 2026_12_13_283300 adds it to
 * parties, items, unit_conversions, stock_locations, assets and documents;
 * operations, activities, schedules, lots and crop_task_templates have it.
 */
trait HasSyncVersion
{
    public static function bootHasSyncVersion(): void
    {
        static::creating(function (Model $model): void {
            if ($model->getAttribute('version') === null) {
                $model->setAttribute('version', 1);
            }
        });

        static::updating(function (Model $model): void {
            if ($model->isDirty('version')) {
                return;
            }

            $ignored = [$model->getUpdatedAtColumn(), ...$model->syncVersionIgnored()];
            $changed = array_diff(array_keys($model->getDirty()), $ignored);

            if ($changed !== []) {
                $model->setAttribute('version', ((int) ($model->getOriginal('version') ?? 1)) + 1);
            }
        });
    }

    /** The version the record is at now. */
    public function syncVersion(): int
    {
        return (int) ($this->getAttribute('version') ?? 1);
    }

    /** Fields whose change does not make a new version. @return list<string> */
    public function syncVersionIgnored(): array
    {
        return property_exists($this, 'syncVersionIgnore') ? array_values((array) $this->syncVersionIgnore) : [];
    }

    /** One new version for a change saved elsewhere (child rows such as party_roles). */
    public function touchSyncVersion(): void
    {
        $this->forceFill(['version' => $this->syncVersion() + 1])->save();
    }
}
