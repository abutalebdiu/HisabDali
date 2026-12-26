<?php

namespace App\Modules\SiteCredits\Support;

use App\Models\Business;
use App\Modules\Reports\Support\ModuleSwitch;
use App\Modules\SiteCredits\Models\CustomerSite;
use App\Support\Access\Access;
use Illuminate\Support\Collection;

/** M64.02 The site in the common sale form: only in a shop of building materials that has sites. Added by hand (batch 38). */
final class SaleSite
{
    /** @return Collection<int, CustomerSite> */
    public static function choices(?Business $b): Collection
    {
        return self::on($b) ? Sites::open($b) : collect();
    }

    public static function on(?Business $b): bool
    {
        return $b !== null && ModuleSwitch::on($b, 'M64') && Access::allows('commerce.hardware.site.view');
    }

    /** What SaleRequest hands on. @param array<string, mixed> $v validated @return array<string, mixed> */
    public static function meta(array $v, ?Business $b): array
    {
        if (blank($v['site_id'] ?? null) || ! self::on($b)) {
            return [];
        }

        return ['extra_meta' => array_filter(['site_id' => (string) $v['site_id'], 'site_over' => Access::allows('commerce.hardware.site.manage') ? (($v['site_over'] ?? null) ?: null) : null])];
    }
}
