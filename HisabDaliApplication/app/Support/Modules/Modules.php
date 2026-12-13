<?php

namespace App\Support\Modules;

use Illuminate\Support\Str;

/**
 * The feature modules in app/Modules (see FOLDER_STRUCTURE.md). Each module
 * keeps all of its own code in one folder:
 *
 *     app/Modules/Items/
 *         crud/items.php           hisab:crud definition
 *         Controllers/ Requests/ Models/
 *         Database/Migrations/ Database/Seeders/
 *         routes/panel/items.php   (or routes/admin/...)
 *         views/items/             view names "items::items.index"
 *         lang/bn/items.php  lang/en/items.php   keys stay "items.title"
 *         Tests/
 *
 * A module's view namespace is its folder name in snake case (Items → items).
 */
class Modules
{
    /** @return array<string, string> folder name => absolute path */
    public static function all(): array
    {
        $modules = [];

        foreach (glob(app_path('Modules/*'), GLOB_ONLYDIR) ?: [] as $path) {
            $modules[basename($path)] = $path;
        }

        ksort($modules);

        return $modules;
    }

    /** View namespace of a module folder: "Items" → "items", "PlatformAdmins" → "platform_admins". */
    public static function viewNamespace(string $folder): string
    {
        return Str::snake($folder);
    }

    /** Route files of every module for one area ("panel" or "admin"). @return list<string> */
    public static function routeFiles(string $area): array
    {
        $files = [];

        foreach (self::all() as $path) {
            foreach (glob("{$path}/routes/{$area}/*.php") ?: [] as $file) {
                $files[] = $file;
            }
        }

        return $files;
    }

    /** Every hisab:crud definition file. @return array<string, string> name => path */
    public static function crudDefinitions(): array
    {
        $definitions = [];

        foreach (self::all() as $path) {
            foreach (glob("{$path}/crud/*.php") ?: [] as $file) {
                $definitions[basename($file, '.php')] = $file;
            }
        }

        ksort($definitions);

        return $definitions;
    }
}
