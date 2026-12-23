<?php

namespace App\Modules\ConBills\Support;

use App\Models\Business;
use App\Modules\ConProjects\Support\ProjectSettings;

/**
 * M45.05 The fixed limits of bills and securities (config
 * hisabdali.con_bills) and what a contractor sets for himself, which stands
 * with the rest of the contractor's settings (ProjectSettings, keys
 * bill_vat_as, bill_tax_as, guarantee_days, security_notice). Added by hand
 * (batch 28).
 */
final class BillSettings
{
    /** Nothing decided: kept apart, and every page of deductions says that the accountant has to decide. */
    public const APART = 'apart';

    public const COST = 'cost';

    private const LIMITS = ['max_lines' => 30, 'per_page' => 25, 'job_time' => '08:40', 'last_step_days' => 7];

    public static function get(string $key): mixed
    {
        return config('hisabdali.con_bills.'.$key, self::LIMITS[$key] ?? null);
    }

    /** @return array{bill_vat_as: ?string, bill_tax_as: ?string, guarantee_days: int, security_notice: bool} */
    public static function of(Business $business): array
    {
        $set = ProjectSettings::of($business);
        $way = fn (string $key) => in_array($set[$key] ?? null, [self::APART, self::COST], true) ? $set[$key] : null;

        return ['bill_vat_as' => $way('bill_vat_as'), 'bill_tax_as' => $way('bill_tax_as'), 'guarantee_days' => (int) ($set['guarantee_days'] ?? 30), 'security_notice' => (bool) ($set['security_notice'] ?? true)];
    }

    /** Where VAT or tax taken off goes today. @param string $kind vat or tax @return string apart or cost */
    public static function treat(Business $business, string $kind): string
    {
        return self::of($business)['bill_'.$kind.'_as'] ?? self::APART;
    }

    /** Has the accountant's answer been written down for both? */
    public static function isDecided(Business $business): bool
    {
        $set = self::of($business);

        return $set['bill_vat_as'] !== null && $set['bill_tax_as'] !== null;
    }

    public static function today(): string
    {
        return ProjectSettings::today();
    }
}
