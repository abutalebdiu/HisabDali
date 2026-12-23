<?php

namespace App\Modules\Depreciation\Support;

use App\Models\Business;
use App\Modules\YearClose\Support\FiscalYear;
use App\Support\Audit\Audit;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * M33.05 What a business sets about depreciation (/panel/depreciation/settings),
 * kept as businesses.settings "depreciation", and what is config only
 * (hisabdali.depreciation). Added by hand (batch 25).
 */
final class DepreciationSettings
{
    public const MONTH = 'month';

    public const YEAR = 'year';

    /** What is lost, what has been lost so far (below zero, beside the cost), and the price of a sold asset against what was left. */
    public const EXPENSE = '5970';

    public const ACCUMULATED = '1490';

    public const GAIN = '4980';

    public const LOSS = '5975';

    /** Bought before the books began: the other side is the opening balance. */
    public const OPENING = '3030';

    public const PAYABLE = '2010';

    public const RECEIVABLE = '1100';

    private const FIXED = [
        'cost_account' => '1400',
        'land_account' => '1410',
        // Fixed asset accounts that hold no thing that wears: what is lost so far, a deposit.
        'not_cost_accounts' => ['1490', '1420'],
        // Kinds of assets that are not put here: animals have books of their own (M30).
        'not_types' => ['animal', 'animal_group'],
        // Land never wears.
        'never_types' => ['land'],
        // Only a proposal, in hundredths of a percent a year. PwC Worldwide Tax Summaries, Bangladesh (rates for the tax); the accountant decides.
        'proposals' => ['building' => 500, 'furniture' => 1000, 'machinery' => 1000, 'motor_vehicle' => 1000, 'vehicle_hire' => 2000, 'computer' => 2500, 'farm_machine' => 1000],
        'proposal_of' => ['building' => 'building', 'machine' => 'farm_machine', 'vehicle' => 'motor_vehicle', 'equipment' => 'furniture', '*' => 'machinery'],
        // In a transport business vehicles are out on hire.
        'hire_types' => ['transport'],
        // Assets in one voucher (two lines each; the ledger takes 500).
        'assets_per_run' => 240,
        // An expense of an asset within so many percent of its cost looks like its price.
        'price_near' => 10,
        'note' => 200,
        'years_max' => 100,
        // Years of a plan that are shown at most.
        'plan_years' => 40,
        'per_page' => 25,
        'start_years' => 8,
        // The notice about a period that is over: only so many days after its last day.
        'news_days' => 20,
        'news_time' => '09:10',
    ];

    public static function get(string $key): mixed
    {
        return config('hisabdali.depreciation.'.$key) ?? data_get(self::FIXED, $key);
    }

    /** @return array{period: string, start_on: string, remind: int} start_on = first day of the first year depreciation is written for */
    public static function of(Business $business): array
    {
        $saved = (array) (($business->settings ?? [])['depreciation'] ?? []);

        return ['period' => in_array($saved['period'] ?? null, [self::MONTH, self::YEAR], true) ? $saved['period'] : self::YEAR,
            'start_on' => (string) ($saved['start_on'] ?? FiscalYear::start(self::today(), $business)), 'remind' => (int) ($saved['remind'] ?? 1)];
    }

    /** The first year stays what it was when the first asset is put in the books. */
    public static function settle(Business $business): void
    {
        if (! isset((($business->settings ?? [])['depreciation'] ?? [])['start_on'])) {
            self::save($business, ['start_on' => self::of($business)['start_on']]);
        }
    }

    /** @param array<string, mixed> $values */
    public static function save(Business $business, array $values): void
    {
        DB::transaction(function () use ($business, $values) {
            $row = Business::query()->whereKey($business->getKey())->lockForUpdate()->firstOrFail();
            $old = self::of($row);
            $new = array_replace($old, array_intersect_key($values, $old));
            $row->forceFill(['settings' => ['depreciation' => $new] + (array) ($row->settings ?? [])])->save();
            $business->setRawAttributes($row->getAttributes(), true);

            if (($changes = Audit::compare($old, $new)) !== []) {
                Audit::record('core.asset.depreciation.settings', $row, summary: __('depreciation.audit.settings', [], 'bn'), changes: $changes, business: $row);
            }
        });
    }

    public static function today(): string
    {
        return CarbonImmutable::now('Asia/Dhaka')->toDateString();
    }

    /** The books are closed up to and with this day. */
    public static function lockDate(Business $business): ?string
    {
        $raw = $business->getAttribute('lock_date');

        return $raw ? CarbonImmutable::parse($raw)->toDateString() : null;
    }

    public static function dayAfter(string $day): string
    {
        return CarbonImmutable::parse($day)->addDay()->toDateString();
    }

    public static function dayBefore(string $day): string
    {
        return CarbonImmutable::parse($day)->subDay()->toDateString();
    }

    /** The proposed rate for an asset. @return array{key: string, bp: int} */
    public static function proposal(string $assetType, string $businessType): array
    {
        $map = (array) self::get('proposal_of');
        $key = (string) ($map[$assetType] ?? $map['*']);

        if ($key === 'motor_vehicle' && in_array($businessType, (array) self::get('hire_types'), true)) {
            $key = 'vehicle_hire';
        }

        return ['key' => $key, 'bp' => (int) ((array) self::get('proposals'))[$key]];
    }

    /**
     * The period of a business that holds a day.
     *
     * @return array{kind: string, starts_on: string, ends_on: string}
     */
    public static function period(Business $business, string $day): array
    {
        if (self::of($business)['period'] === self::MONTH) {
            $d = CarbonImmutable::parse($day);

            return ['kind' => self::MONTH, 'starts_on' => $d->startOfMonth()->toDateString(), 'ends_on' => $d->endOfMonth()->toDateString()];
        }

        $year = FiscalYear::of($day, $business);

        return ['kind' => self::YEAR, 'starts_on' => $year['starts_on'], 'ends_on' => $year['ends_on']];
    }
}
