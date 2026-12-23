<?php

namespace App\Modules\Commission\Middleware;

use App\Http\Middleware\CheckPermission;
use App\Modules\Sync\Middleware\RequireModule;
use App\Support\Access\Access;
use App\Support\Access\CurrentBusiness;
use App\Support\Fields\CustomFields;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * M18.05, M81.09 The door of /panel/seller/dues: open for a shop (M15) with
 * the permission of a seller's dues, and for a provider of services (M81),
 * where whoever sees the money of services sees it too. Sending word of a
 * payment asks for commerce.seller.dues.pay in both. The two old checks do
 * the rest: `module:` (also: a suspended business writes nothing) and then
 * `permission:`. Added by hand (batch 23).
 */
class DuesDoor
{
    private const WAYS = [
        'view' => [['M15', 'commerce.seller.dues.view'], ['M81', 'commerce.service.money.view'], ['M81', 'commerce.seller.dues.view']],
        'pay' => [['M15', 'commerce.seller.dues.pay'], ['M81', 'commerce.seller.dues.pay']],
        // The account online money goes to (M18.11): /panel/seller/payouts and /panel/seller/online_money have this door too.
        'payout' => [['M15', 'commerce.seller.payout.update'], ['M81', 'commerce.seller.payout.update']],
    ];

    public function handle(Request $request, Closure $next, string $do = 'view'): Response
    {
        [$module, $permission] = self::way($do);

        return app(RequireModule::class)->handle($request, fn (Request $r) => app(CheckPermission::class)->handle($r, $next, $permission), $module);
    }

    /** The first way this person has in; without one, the way of the module that is on. @return array{0: string, 1: string} */
    private static function way(string $do): array
    {
        $on = ($business = CurrentBusiness::get()) === null ? [] : CustomFields::modulesOn($business);
        $ways = collect(self::WAYS[$do])->filter(fn (array $w) => in_array($w[0], $on, true))->values();

        return $ways->first(fn (array $w) => Access::allows($w[1])) ?? $ways->first() ?? self::WAYS[$do][0];
    }
}
