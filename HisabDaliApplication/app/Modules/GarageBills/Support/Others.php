<?php

namespace App\Modules\GarageBills\Support;

use App\Modules\GarageBills\Models\GarageBill;
use App\Modules\GarageJobs\Models\GarageJob;

/** M84.03 What the bill of a garage says to its neighbours, in the same transaction: the commission of the mechanics (M84.04), the warranty and the next service (M84.05). Added by hand (batch 47). */
final class Others
{
    private const COMMISSION = 'App\Modules\GarageMechanics\Support\Commission';

    private const COVER = 'App\Modules\GarageWarranties\Support\Cover';

    private const COMEBACKS = 'App\Modules\GarageWarranties\Support\Comebacks';

    private const REMINDERS = 'App\Modules\GarageReminders\Support\Reminders';

    /** @param array<string, mixed> $data as JobMoney::bill() takes it */
    public static function billed(GarageBill $bill, array $data, string $userId): void
    {
        self::call(self::COMMISSION, 'billed', $bill, $userId);
        self::call(self::COVER, 'fromBill', $bill, (array) ($data['warranty'] ?? []), $userId);
        self::call(self::REMINDERS, 'fromBill', $bill, (array) ($data['reminder'] ?? []), $userId);
    }

    /** Asked before a bill goes: a commission that was reckoned already refuses. */
    public static function mayGo(GarageBill $bill): void
    {
        self::call(self::COMMISSION, 'mayGo', $bill);
    }

    public static function billGone(GarageBill $bill): void
    {
        self::call(self::COMMISSION, 'billGone', $bill);
        // The next services of the bill go with its warranty.
        self::call(self::COVER, 'billGone', $bill);
    }

    /** Lines of a job that came back under warranty and are not charged. @return list<string> ids of job lines */
    public static function freeLines(GarageJob $job): array
    {
        return array_values((array) (self::call(self::COMEBACKS, 'freeIds', $job) ?? []));
    }

    /** What the paper of the customer says about the warranty. @return list<string> */
    public static function warranty(GarageJob $job): array
    {
        return array_values(collect(self::call(self::COVER, 'words', $job) ?? [])->map(strval(...))->filter()->all());
    }

    /** What the paper says about the next service. @return list<string> */
    public static function next(GarageJob $job): array
    {
        return array_values(collect(self::call(self::REMINDERS, 'words', $job) ?? [])->map(strval(...))->filter()->all());
    }

    /** Rules, digits and names of the fields these neighbours put on the page of the bill. @return array{rules: array<string, mixed>, numeric: list<string>, names: array<string, string>} */
    public static function fields(): array
    {
        $out = ['rules' => [], 'numeric' => [], 'names' => []];

        foreach ([self::COVER, self::REMINDERS] as $class) {
            $out['rules'] += (array) self::call($class, 'rules');
            $out['numeric'] = [...$out['numeric'], ...(array) self::call($class, 'numericFields')];
            $out['names'] += (array) self::call($class, 'attributes');
        }

        return $out;
    }

    private static function call(string $class, string $method, mixed ...$with): mixed
    {
        return class_exists($class) && method_exists($class, $method) ? $class::$method(...$with) : null;
    }
}
