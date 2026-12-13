<?php

namespace App\Providers;

use App\Support\Access\Access;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        //
    }

    public function boot(): void
    {
        // @allowed('core.business.member.create') ... @endallowed: show a button
        // only to people who may use it. The route check is the protection;
        // this only keeps the page tidy (FR-M02.03-R07).
        Blade::if('allowed', fn (string $key) => Access::allows($key));
    }
}
