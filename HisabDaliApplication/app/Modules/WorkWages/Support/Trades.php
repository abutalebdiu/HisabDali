<?php

namespace App\Modules\WorkWages\Support;

use App\Models\Operation;

/**
 * M70.03, M71.03, M72.03 (and M84.04, batch 47) Which trade a page or a row of wages belongs to: a
 * small factory, a furniture workshop or a brick kiln. The same tables and
 * the same code serve all; module, permissions, vouchers and the names
 * of the routes are of the trade. Added by hand (batch 42).
 */
final class Trades
{
    public const FACTORY = 'factory';

    public const FURNITURE = 'furniture';

    public const BRICK = 'brick';

    /** Batch 47 (M84.04). */
    public const GARAGE = 'garage';

    /** trade => module, area of permissions, voucher of a reckoning, voucher of a payment, start of the route names, who writes work (without wage.view no sum), kind of order or season */
    private const ALL = [
        self::FACTORY => ['module' => 'M70', 'area' => 'commerce.factory', 'wage' => 'factory_wage', 'pay' => 'factory_wage_pay', 'route' => 'panel.factory_wages.', 'record' => 'commerce.factory.order.record', 'operation' => Operation::FACTORY_ORDER],
        self::FURNITURE => ['module' => 'M71', 'area' => 'commerce.furniture', 'wage' => 'furniture_wage', 'pay' => 'furniture_wage_pay', 'route' => 'panel.furniture_wages.', 'record' => 'commerce.furniture.make.record', 'operation' => Operation::FURNITURE_ORDER],
        self::BRICK => ['module' => 'M72', 'area' => 'commerce.brick', 'wage' => 'brick_wage', 'pay' => 'brick_wage_pay', 'route' => 'panel.brick_wages.', 'record' => 'commerce.brick.season.record', 'operation' => Operation::BRICK_SEASON],
        self::GARAGE => ['module' => 'M84', 'area' => 'service.garage', 'wage' => 'garage_wage', 'pay' => 'garage_wage_pay', 'route' => 'panel.garage_wages.', 'record' => 'service.garage.job.record', 'operation' => Operation::GARAGE_JOB],
    ];

    /** @return list<string> */
    public static function keys(): array
    {
        return array_keys(self::ALL);
    }

    /** @return array{module: string, area: string, wage: string, pay: string, route: string, record: string, operation: string} */
    public static function get(string $trade): array
    {
        return self::ALL[$trade] ?? throw new \InvalidArgumentException('Unknown trade: '.$trade);
    }

    /** Contractors (a sardar, somebody who takes work by the job) stand in this trade without HR. */
    public static function hasContractors(string $trade): bool
    {
        return in_array($trade, [self::BRICK, self::GARAGE], true);
    }

    /** Is work paid by the piece, with goods and steps? Not in a garage: there it is a commission, an agreed sum or the day. */
    public static function hasPieces(string $trade): bool
    {
        return $trade !== self::GARAGE;
    }

    /** The words of this trade where it has its own, else the common ones (lang work_wages). */
    public static function words(string $key, string $trade): string
    {
        $own = 'work_wages.'.$key.'_'.$trade;

        return (string) __(trans()->has($own) ? $own : 'work_wages.'.$key);
    }

    /** The trade whose wages (or their payment) this voucher type writes; null for every other type. */
    public static function ofVoucher(string $type): ?string
    {
        foreach (self::ALL as $trade => $t) {
            if ($type === $t['wage'] || $type === $t['pay']) {
                return $trade;
            }
        }

        return null;
    }
}
