<?php

namespace App\Modules\AccountSecurity\Support;

use Illuminate\Auth\Events\Login;
use Illuminate\Auth\Events\Logout;

/**
 * The sign-in hook of M01.05. Added by hand. Not registered by itself: the
 * lead adds two lines to AppServiceProvider::boot() (see the build report):
 *
 *     Event::listen(Login::class, [DeviceEvents::class, 'login']);
 *     Event::listen(Logout::class, [DeviceEvents::class, 'logout']);
 *
 * Only the website guard ("web") counts; an admin sign-in is not a device.
 */
class DeviceEvents
{
    public static function login(Login $event): void
    {
        if ($event->guard !== 'web' || ! $event->user instanceof \App\Models\User || ! app()->bound('request')) {
            return;
        }

        Devices::recordSignIn($event->user, request());
    }

    public static function logout(Logout $event): void
    {
        if ($event->guard !== 'web' || ! app()->bound('request')) {
            return;
        }

        Devices::loggedOut($event->user instanceof \App\Models\User ? $event->user : null, request());
    }
}
