<?php

namespace App\Providers;

use App\Support\Access\Access;
use App\Modules\AccountSecurity\Support\DeviceEvents;
use Illuminate\Auth\Events\Login;
use Illuminate\Auth\Events\Logout;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        // Business SMS gateway (M22.06): the log gateway unless HISAB_SMS_GATEWAY says otherwise.
        $this->app->bind(\App\Modules\Sms\Support\SmsGateway::class, fn () => \App\Modules\Sms\Support\SmsGateways::make());
    }

    public function boot(): void
    {
        // Batch 51: whose word is taken for the address of a visitor (HISAB_TRUSTED_PROXIES).
        \App\Modules\LaunchReview\Support\Proxies::register();

        // Device list (M01.05): note each sign-in and sign-out.
        Event::listen(Login::class, [DeviceEvents::class, 'login']);
        Event::listen(Logout::class, [DeviceEvents::class, 'logout']);

        // M25.06: removing a member queues a wipe order for their phones.
        \App\Modules\AccountSecurity\Support\MembershipWatcher::register();

        // M25.05: note hard deletes of synced records so phones remove them too.
        \App\Modules\Sync\Support\Tombstones::observe();

        // M15.12: online products follow their product, stock and price lists (batch 12).
        \App\Modules\Listings\Support\ListingWatch::register();
        // M16.06 (batch 13): the shop's lists follow a seller's place and delivery rules at once.
        \App\Modules\Storefront\Support\ShopSellers::register();

        // M13.20 (batch 21): the lock date of a business never goes back into a closed year.
        \App\Modules\YearClose\Support\YearCloses::watch();
        // M23.07 (batch 23): after an entry of the ledger, and after the answer has gone, a look at the month's budget.
        \App\Modules\Budgets\Support\Alerts::watch();
        // M53.03 (batch 33): the same for the year's budget of a family.
        \App\Modules\FamilyYear\Support\YearAlerts::watch();

        // @allowed('core.business.member.create') ... @endallowed: show a button
        // only to people who may use it. The route check is the protection;
        // this only keeps the page tidy (FR-M02.03-R07).
        Blade::if('allowed', fn (string $key) => Access::allows($key));
    }
}
