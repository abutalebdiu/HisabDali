<?php

namespace App\Modules\BusinessTypes\Support;

use App\Modules\BusinessTypes\Database\Seeders\BusinessTypeSeeder;
use App\Modules\BusinessTypes\Models\BusinessType;
use App\Modules\ModuleRegistry\Database\Seeders\PlatformModuleSeeder;
use App\Support\Site\BusinessGuide;
use App\Support\Site\SiteContent;

/**
 * M31.02 Brings the table of business types up to the code: types that are
 * missing are added, and a row that no admin ever changed (no line in its
 * history) gets the names, icon, group, order, menus and module lists of the
 * code, open when its own modules are built. A row an admin changed or made
 * stays exactly as it is. Run by the seeder and by the migration of batch 49,
 * so an old database and an empty one end up the same. Added by hand (batch 49).
 */
final class TypeSync
{
    /** @return list<string> keys that were added or changed */
    public static function run(): array
    {
        $rows = BusinessType::query()->withCount('changes')->get()->keyBy('key');
        $done = [];

        foreach (SiteContent::businessTypes() as $i => $type) {
            $row = $rows->get($type['code']);

            if ($row !== null && $row->changes_count > 0) {
                continue;
            }

            $row ??= new BusinessType;
            unset($row->changes_count);
            $row->forceFill(self::fromCode($type, $i));

            if (! $row->exists || $row->isDirty()) {
                $row->save();
                $done[] = $type['code'];
            }
        }

        BusinessTypeCatalog::flush();

        return $done;
    }

    /** @param array{code: string, icon: string, bn: string, en: string} $type */
    private static function fromCode(array $type, int $place): array
    {
        $guide = BusinessGuide::find($type['code']);
        $preset = BusinessGuide::moduleCodes($type['code']);
        $built = array_diff($preset['own'], PlatformModuleSeeder::BUILT) === [];

        return [
            'key' => $type['code'],
            'name_bn' => $type['bn'],
            'name_en' => $type['en'],
            'group' => $guide['group'],
            'icon' => $type['icon'],
            'release' => BusinessTypeSeeder::RELEASES[$type['code']] ?? 'r4',
            'sort' => ($place + 1) * 10,
            'status' => $built ? BusinessType::OPEN : BusinessType::COMING,
            'preset' => $preset,
            'menus' => $guide['menus'],
        ];
    }
}
