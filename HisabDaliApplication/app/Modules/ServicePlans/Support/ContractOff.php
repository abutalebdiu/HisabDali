<?php

namespace App\Modules\ServicePlans\Support;

use App\Modules\ServiceBills\Support\BillFigures;
use App\Modules\ServiceBookings\Models\ServiceBooking;
use App\Modules\ServicePlans\Models\ServiceContract;

/**
 * M81.16 What a yearly contract takes off extra work on one of its visits:
 * the percent of labour and of parts that stand in its own terms. Only when
 * the contract runs on the day of the work: the day it began, or the booked
 * day while it has not. A visit never has the discount of a member as well
 * (Members::terms), so there is one discount at most. Reads only; the bill
 * keeps what came of it. Added by hand (batch 51).
 */
final class ContractOff
{
    /** @return array{number: string, labour_bp: int, parts_bp: int}|null null: no visit of a contract, nothing agreed, or it does not run then */
    public static function of(ServiceBooking $booking): ?array
    {
        $c = $booking->service_contract_id === null ? null : ServiceContract::query()->find($booking->service_contract_id);

        return $c !== null && self::runs($c, $booking) && ($off = self::terms($c)) !== null ? $off : null;
    }

    /** What was agreed, running or not. @return array{number: string, labour_bp: int, parts_bp: int}|null */
    public static function terms(ServiceContract $c): ?array
    {
        [$labour, $parts] = array_map(fn (string $key) => max(0, min(10000, (int) $c->term($key, 0))), ['labour_bp', 'parts_bp']);

        return $labour + $parts > 0 ? ['number' => (string) $c->number, 'labour_bp' => $labour, 'parts_bp' => $parts] : null;
    }

    public static function runs(ServiceContract $c, ServiceBooking $booking): bool
    {
        $day = $booking->started_at?->copy()->timezone('Asia/Dhaka')->toDateString() ?? $booking->day->toDateString();

        return $c->ran() && $day >= $c->starts_on->toDateString() && $day <= $c->ends_on->toDateString()
            && ($c->state !== ServiceContract::CANCELLED || ($booking->started_at !== null && $c->closed_at !== null && $c->closed_at->gte($booking->started_at)));
    }

    /** The line of the bill: which contract, and how much of what. @param array{number: string, labour_bp: int, parts_bp: int} $off */
    public static function line(array $off, string $locale): string
    {
        $what = [];

        foreach (['labour', 'parts'] as $of) {
            $off[$of.'_bp'] > 0 && $what[] = __('service_contracts.job.less_'.$of, ['n' => BillFigures::percent($off[$of.'_bp'], $locale)], $locale);
        }

        return (string) __('service_contracts.job.line', ['number' => $locale === 'en' ? $off['number'] : strtr($off['number'], array_combine(range('0', '9'), ['০', '১', '২', '৩', '৪', '৫', '৬', '৭', '৮', '৯'])), 'what' => implode(', ', $what)], $locale);
    }
}
