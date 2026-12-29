<?php

namespace App\Modules\WorkWages\Database\Seeders;

use App\Models\Account;
use App\Models\Business;
use App\Modules\FactoryOrders\Models\FactoryRun;
use App\Modules\Hr\Models\Employee;
use App\Modules\Hr\Support\AttendanceWriter;
use App\Modules\Hr\Support\HrException;
use App\Modules\Parties\Models\Party;
use App\Modules\WorkWages\Models\WorkEntry;
use App\Modules\WorkWages\Models\WorkWageRate;
use App\Modules\WorkWages\Models\WorkWageRun;
use App\Modules\WorkWages\Support\Entries;
use App\Modules\WorkWages\Support\Pays;
use App\Modules\WorkWages\Support\People;
use App\Modules\WorkWages\Support\Rates;
use App\Modules\WorkWages\Support\Reckon;
use App\Modules\WorkWages\Support\RunMakers;
use App\Modules\WorkWages\Support\Trades;
use App\Modules\WorkWages\Support\WageException;
use App\Modules\WorkWages\Support\Works;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Local demo for M70.03, M71.03, M72.03, called by the demo seeders of a
 * factory, a furniture workshop and a brick kiln inside the open business:
 * sample rates, work of two makers (or of the sardars that are there), one
 * reckoning with a part of it paid. People and sums are invented. Names of
 * workers come only with HR: a factory or workshop without it gets nothing.
 * Does nothing when a reckoning is there. Added by hand (batch 42).
 */
final class WorkWagesDemo
{
    public static function fill(Business $b, string $trade, string $userId): void
    {
        $b = $b->fresh();
        $there = fn (string $model) => $model::query()->withoutGlobalScope('business')->where('business_id', $b->getKey())->where('trade', $trade)->exists();

        if ($there(WorkWageRun::class) || ($trade !== Trades::BRICK && ($there(WorkWageRate::class) || ! People::hrOn($b)))) {
            return;
        }

        DB::transaction(function () use ($b, $trade, $userId) {
            $who = match ($trade) {
                Trades::FACTORY => self::factory($b, $userId), Trades::FURNITURE => self::furniture($b, $userId), default => self::brick($b),
            };

            if ($who === null) {
                return;
            }

            $today = CarbonImmutable::now('Asia/Dhaka')->toDateString();
            $sum = Reckon::plan($b, $trade, $today, $who)['people'][$who]['sum'] ?? 0;

            if ($sum > 0) {
                Reckon::save($b, $trade, $today, [$who => ['seen' => $sum]], (string) Str::uuid(), $userId);
                $cash = (string) Account::query()->withoutGlobalScope('business')->where('business_id', $b->getKey())->where('code', '1010')->value('id');
                Pays::pay($b, $trade, [$who => max(1, intdiv($sum, 200)) * 100], ['account_id' => $cash, 'day' => $today, 'key' => (string) Str::uuid(), 'note' => 'নমুনা'], $userId);
            }
        });
    }

    /** The runs that are there get makers; a third is paid by the day. */
    private static function factory(Business $b, string $userId): string
    {
        [$first, $second, $helper] = array_map(fn (string $n) => self::person($b, $n, $userId), ['জসিম অপারেটর (নমুনা)', 'রুবেল অপারেটর (নমুনা)', 'মিনতি সহকারী (নমুনা)']);
        $runs = FactoryRun::query()->withoutGlobalScope('business')->where('business_id', $b->getKey())->where('state', FactoryRun::DONE)->where('good', '>', 0)->orderBy('day')->orderBy('id')->get();
        $from = ($runs->min('day') ?? CarbonImmutable::now('Asia/Dhaka')->subWeek())->format('Y-m-d');
        self::rate($b, Trades::FACTORY, ['basis' => 'piece', 'per_qty' => '100', 'rate_paisa' => 150_00, 'starts_on' => $from], $userId);
        self::rate($b, Trades::FACTORY, ['basis' => 'day', 'party_id' => $helper, 'rate_paisa' => 450_00, 'starts_on' => $from], $userId);

        // The last one stays without a name, as on the page to fill.
        foreach ($runs->slice(0, -1)->values() as $i => $run) {
            RunMakers::write($run, $i % 2 ? [['id' => $second, 'step' => null, 'share' => 1, 'paisa' => null]] : [['id' => $first, 'step' => null, 'share' => 2, 'paisa' => null], ['id' => $second, 'step' => null, 'share' => 1, 'paisa' => null]], $userId);
        }

        self::came($b, [$first, $second, $helper], $userId);

        return $first;
    }

    /** Woodwork for an agreed sum on the first open order, polishing by the piece, and a job that still waits for its sum. */
    private static function furniture(Business $b, string $userId): string
    {
        [$first, $second] = array_map(fn (string $n) => self::person($b, $n, $userId), ['নিখিল মিস্ত্রি (নমুনা)', 'বাবুল পালিশ মিস্ত্রি (নমুনা)']);
        $day = fn (int $ago) => CarbonImmutable::now('Asia/Dhaka')->subDays($ago)->toDateString();
        $orders = array_keys(Works::options($b, Trades::FURNITURE));
        self::rate($b, Trades::FURNITURE, ['basis' => 'piece', 'step' => 'পালিশ', 'per_qty' => '1', 'rate_paisa' => 600_00, 'starts_on' => $day(10)], $userId);
        $write = fn (string $who, int $ago, array $more) => Entries::write($b, Trades::FURNITURE, ['party_id' => $who, 'day' => $day($ago)] + $more, $userId);
        $write($first, 3, ['kind' => WorkEntry::JOB, 'step' => 'কাঠের কাজ', 'amount_paisa' => 5500_00, 'words' => 'নমুনা', 'operation_id' => $orders[0] ?? null]);
        $write($second, 2, ['kind' => WorkEntry::PIECE, 'step' => 'পালিশ', 'qty' => '2', 'words' => 'নমুনা', 'operation_id' => $orders[0] ?? null]);
        $write($first, 1, ['kind' => WorkEntry::JOB, 'step' => 'নকশা', 'words' => 'নমুনা', 'operation_id' => $orders[1] ?? $orders[0] ?? null]);
        self::came($b, [$first, $second], $userId);

        return $first;
    }

    /** Work of the sardars is there already (BrickDemoSeeder); one who has some is reckoned. */
    private static function brick(Business $b): ?string
    {
        $id = Entries::query($b, Trades::BRICK)->where('contract', true)->whereNull('run_id')->where('amount_paisa', '>', 0)->groupBy('party_id')->selectRaw('party_id, count(*) as n')->orderByDesc('n')->orderBy('party_id')->toBase()->value('party_id');

        return $id === null ? null : (string) $id;
    }

    /** @param array<string, mixed> $data */
    private static function rate(Business $b, string $trade, array $data, string $userId): void
    {
        Rates::put($b, $trade, $data + ['note' => 'নমুনা'], $userId);
    }

    /** Here yesterday and today, as far as HR takes it. @param list<string> $people */
    private static function came(Business $b, array $people, string $userId): void
    {
        $staff = Employee::query()->withoutGlobalScope('business')->where('business_id', $b->getKey())->whereIn('party_id', $people)->pluck('id')->mapWithKeys(fn ($id) => [(string) $id => 'present'])->all();

        try {
            AttendanceWriter::sheet($b, CarbonImmutable::now('Asia/Dhaka')->toDateString(), $staff, null, $userId);
        } catch (HrException) {
            // A closed month: the attendance stays as it is.
        }
    }

    /** Him, or the one from an earlier run whose tables were rolled back. @return string party id */
    private static function person(Business $b, string $name, string $userId): string
    {
        $there = Party::query()->withoutGlobalScope('business')->where('business_id', $b->getKey())->where('name', $name)->value('id');

        try {
            return (string) ($there ?? People::add($b, ['name' => $name], $userId)->getKey());
        } catch (WageException $e) {
            throw new \RuntimeException($e->userMessage());
        }
    }
}
