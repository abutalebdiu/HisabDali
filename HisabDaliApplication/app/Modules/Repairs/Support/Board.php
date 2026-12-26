<?php

namespace App\Modules\Repairs\Support;

use App\Models\Business;
use App\Modules\Repairs\Models\RepairTicket as T;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/** M63.03 Tickets for who repairs, by what has to be done first: late, today, tomorrow, later and without a day. Reads only. Added by hand (batch 38). */
final class Board
{
    public const GROUPS = ['late', 'today', 'tomorrow', 'later', 'no_day'];

    /** @return array<string, array{tickets: Collection<int, T>, count: int}> */
    public static function groups(Business $business, ?string $step = null): array
    {
        $out = [];

        foreach (self::GROUPS as $key) {
            $query = self::part($business, $key)->when($step, fn ($q) => $q->where('step', $step));
            $count = (clone $query)->count();
            $out[$key] = ['count' => $count, 'tickets' => $count === 0 ? collect() : $query->with(['faultKind', 'parts.item.baseUnit'])->orderBy('due_on')->orderBy('serial')->limit((int) RepairSettings::get('board_max'))->get()];
        }

        return $out;
    }

    /** @return Builder<T> */
    public static function part(Business $business, string $key): Builder
    {
        $now = CarbonImmutable::now('Asia/Dhaka');
        [$today, $tomorrow] = [$now->toDateString(), $now->addDay()->toDateString()];
        $query = Tickets::query($business)->whereIn('state', [T::PLANNED, T::ACTIVE]);

        return match ($key) {
            'late' => $query->where('due_on', '<', $today),
            'today' => $query->where('due_on', $today),
            'tomorrow' => $query->where('due_on', $tomorrow),
            'later' => $query->where('due_on', '>', $tomorrow),
            default => $query->whereNull('due_on'),
        };
    }

    /** Tickets at each step before they are ready. @return array<string, int> */
    public static function steps(Business $business): array
    {
        $found = Tickets::query($business)->whereIn('state', [T::PLANNED, T::ACTIVE])->groupBy('step')->selectRaw('step, count(*) as n')->toBase()->pluck('n', 'step');

        return collect(T::WORK)->mapWithKeys(fn (string $s) => [$s => (int) ($found[$s] ?? 0)])->all();
    }
}
