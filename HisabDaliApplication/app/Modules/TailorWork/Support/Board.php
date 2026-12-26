<?php

namespace App\Modules\TailorWork\Support;

use App\Models\Business;
use App\Modules\TailorMeasures\Support\TailorSettings;
use App\Modules\TailorOrders\Models\TailorOrder;
use App\Modules\TailorOrders\Models\TailorPiece;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/** M62.03 Orders by what has to be done first: trials, then deliveries that are late, of today, tomorrow and later. Reads only. Added by hand (batch 37). */
final class Board
{
    public const WORK = ['trial_late', 'trial_today', 'late', 'today', 'tomorrow', 'later'];

    public const DELIVERY = ['late', 'today', 'tomorrow', 'ready'];

    /**
     * @param  list<string>  $keys
     * @return array<string, array{orders: Collection<int, TailorOrder>, count: int}>
     */
    public static function groups(Business $business, array $keys, ?string $step = null, bool $delivery = false): array
    {
        $out = [];
        $seen = [];

        foreach ($keys as $key) {
            // On the board of the work an order stands once: a trial that is due comes before its delivery.
            $query = self::part($business, $key, $delivery)->when($step, fn ($q) => $q->whereHas('pieces', fn ($p) => $p->where('step', $step)))->when(! $delivery && $seen !== [], fn ($q) => $q->whereNotIn('tailor_orders.id', $seen));
            $count = (clone $query)->count();
            $orders = $count === 0 ? new \Illuminate\Database\Eloquent\Collection : $query->with(['party', 'lines.garment', 'pieces'])->orderBy($key === 'trial_late' || $key === 'trial_today' ? 'trial_on' : 'due_on')->orderByDesc('urgent')->orderBy('serial')->limit((int) TailorSettings::get('board_max'))->get();
            $delivery || array_push($seen, ...$orders->modelKeys());
            $out[$key] = ['orders' => $orders, 'count' => $count];
        }

        return $out;
    }

    /** @return Builder<TailorOrder> */
    public static function part(Business $business, string $key, bool $delivery = false): Builder
    {
        $now = CarbonImmutable::now('Asia/Dhaka');
        [$today, $tomorrow] = [$now->toDateString(), $now->addDay()->toDateString()];
        $query = TailorOrder::query()->withoutGlobalScope('business')->where('tailor_orders.business_id', $business->getKey());

        if ($key === 'ready') {
            return $query->where('state', TailorOrder::READY);
        }

        // Trials: only while a piece still waits for it. The work ends when all is ready, the delivery when all is given.
        $query->whereIn('state', $delivery ? TailorOrder::OPEN : [TailorOrder::PLANNED, TailorOrder::ACTIVE]);
        $waits = fn (Builder $q) => $q->whereHas('pieces', fn ($p) => $p->whereNull('tried_at')->whereIn('step', [TailorPiece::NEW, TailorPiece::CUT, TailorPiece::SEW, TailorPiece::TRIAL]));

        return match ($key) {
            'trial_late' => $waits($query->where('trial_on', '<', $today)),
            'trial_today' => $waits($query->where('trial_on', $today)),
            'late' => $query->where('due_on', '<', $today),
            'today' => $query->where('due_on', $today),
            'tomorrow' => $query->where('due_on', $tomorrow),
            default => $query->where('due_on', '>', $tomorrow),
        };
    }

    /** Pieces at each step, of orders that are open. @return array<string, int> */
    public static function steps(Business $business): array
    {
        $found = TailorPiece::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->where('step', '!=', TailorPiece::GIVEN)->whereHas('order', fn ($q) => $q->whereIn('state', TailorOrder::OPEN))
            ->groupBy('step')->selectRaw('step, count(*) as n')->toBase()->pluck('n', 'step');

        return collect(TailorPiece::STEPS)->mapWithKeys(fn (string $s) => [$s => (int) ($found[$s] ?? 0)])->all();
    }
}
