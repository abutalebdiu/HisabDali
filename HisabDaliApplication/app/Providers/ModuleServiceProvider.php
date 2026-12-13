<?php

namespace App\Providers;

use App\Support\Modules\Modules;
use Illuminate\Support\ServiceProvider;

/**
 * Plugs every folder in app/Modules into Laravel: its views (as the
 * namespace "<module>::"), its language files (same keys as before, for
 * example "items.title") and its migrations. Routes are loaded by
 * routes/panel.php and routes/admin.php. See FOLDER_STRUCTURE.md.
 */
class ModuleServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        foreach (Modules::all() as $folder => $path) {
            if (is_dir("{$path}/views")) {
                $this->loadViewsFrom("{$path}/views", Modules::viewNamespace($folder));
            }

            if (is_dir("{$path}/lang")) {
                $this->app['translator']->addPath("{$path}/lang");
            }

            if (is_dir("{$path}/Database/Migrations")) {
                $this->loadMigrationsFrom("{$path}/Database/Migrations");
            }
        }
    }
}
