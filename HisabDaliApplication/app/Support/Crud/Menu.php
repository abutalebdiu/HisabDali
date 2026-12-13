<?php

namespace App\Support\Crud;

use App\Support\Modules\Modules;
use Illuminate\Support\Facades\Route;

/**
 * Side menu entries for one area ('panel' or 'admin'): one for every module
 * made from a hisab:crud definition (app/Modules/<Module>/crud/) with that 'area' whose routes are loaded.
 * The label comes from lang/<locale>/<route>.php "title".
 */
class Menu
{
    /** @return list<array{route: string, label: string, active: bool}> */
    public static function items(string $area = 'panel'): array
    {
        $items = [];

        foreach (Modules::crudDefinitions() as $file) {
            $definition = require $file;
            $route = $definition['route'] ?? null;
            $name = "{$area}.{$route}";

            if (! $route || ($definition['area'] ?? 'panel') !== $area
                || ($definition['menu'] ?? true) === false || ! Route::has("{$name}.index")) {
                continue;
            }

            $items[] = [
                'route' => "{$name}.index",
                'label' => __("{$route}.title"),
                'active' => request()->routeIs("{$name}.*"),
            ];
        }

        return $items;
    }
}
