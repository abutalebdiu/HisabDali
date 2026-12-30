<?php

namespace App\Modules\ModuleRegistry\Support;

use App\Models\Business;
use App\Models\Voucher;
use App\Modules\Purchases\Support\Suppliers;
use App\Modules\Sales\Support\SalesBook;
use Illuminate\Support\Str;

/**
 * M31.03 Sales (M12) or purchases (M11) switched off by the owner: nothing new
 * is written, but what is owed must still be paid. As long as the business has
 * papers of the module, the keys of config business.module_doors_stay stay
 * open: collecting, paying a supplier, looking at and printing old papers,
 * undoing a payment, and the VAT register of that side. Stopped for everybody
 * by an admin is stopped (BusinessModules::closed). The menu line stays while
 * something is owed.
 *
 * Added by hand (batch 51).
 */
final class OldPapers
{
    /** The page behind this key stays open though its module is off here. */
    public static function stays(Business $business, string $code, string $permission): bool
    {
        return in_array($permission, (array) config('hisabdali.business.module_doors_stay.'.$code.'.keys', []), true) && self::written($business, $code);
    }

    /** There are papers of the module, undone ones too. False for a module without such a list, and for one an admin stopped. */
    public static function written(Business $business, string $code): bool
    {
        $types = (array) config('hisabdali.business.module_doors_stay.'.$code.'.vouchers', []);

        return $types !== [] && ! BusinessModules::stopped($code) && self::once($business, 'written.'.$code, fn () => Voucher::withoutGlobalScope('business')
            ->where('business_id', $business->getKey())->whereIn('voucher_type', $types)->exists());
    }

    /** Somebody still owes the business (M12) or is owed by it (M11). */
    public static function owed(Business $business, string $code): bool
    {
        return self::once($business, 'owed.'.$code, fn () => array_filter(match ($code) {
            'M12' => SalesBook::receivables((string) $business->getKey()),
            'M11' => Suppliers::owedAll($business),
            default => [],
        }, fn (int $paisa) => $paisa !== 0) !== []);
    }

    /** May this line of the menu stand there? Only asked for lines behind a door that is closed here. */
    public static function inMenu(?Business $business, string $line, string $permission): bool
    {
        foreach ($business === null ? [] : (array) config('hisabdali.business.module_doors', []) as $code => $prefixes) {
            if (Str::startsWith($permission, $prefixes) && BusinessModules::closed($business, (string) $code)) {
                return in_array($line, (array) config('hisabdali.business.module_doors_stay.'.$code.'.menu', []), true) && self::owed($business, (string) $code);
            }
        }

        return true;
    }

    /** Asked for every link of a page: looked up once a request. */
    private static function once(Business $business, string $key, \Closure $look): bool
    {
        $attributes = request()->attributes;
        $have = (array) $attributes->get('modules.old_papers', []);
        $key = $business->getKey().'.'.$key;

        if (! array_key_exists($key, $have)) {
            $have[$key] = (bool) $look();
            $attributes->set('modules.old_papers', $have);
        }

        return $have[$key];
    }

    public static function flush(): void
    {
        request()->attributes->remove('modules.old_papers');
    }
}
