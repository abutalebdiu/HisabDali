<?php

namespace App\Modules\LaundryWork\Support;

use App\Models\Business;
use App\Modules\LaundryOrders\Models\LaundryOrder;
use App\Modules\LaundryOrders\Models\LaundryPiece;
use App\Modules\LaundryPrices\Support\LaundrySettings;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/** M43.03 The orders of a laundry by when they are to be ready, pieces somebody has to look for or talk about, and clothes nobody came for. Reads only. Added by hand (batch 27). */
final class WorkBoard
{
    public const GROUPS = ['late', 'today', 'tomorrow', 'later', 'ready'];

    /**
     * Each part with its first orders (config laundry.board_max) and how many there are.
     *
     * @return array<string, array{orders: Collection<int, LaundryOrder>, count: int}>
     */
    public static function groups(Business $business, ?string $only = null): array
    {
        $max = $only === null ? (int) LaundrySettings::get('board_max') : 500;
        $out = [];

        foreach ($only === null ? self::GROUPS : [$only] as $key) {
            $query = self::part($business, $key);
            $count = (clone $query)->count();
            // Express first inside a day, then by the hour that was agreed, then who came first.
            $query = $key === 'ready' ? $query->orderBy('ready_at')->orderBy('serial') : $query->orderBy('due_on')->orderByDesc('express')->orderByRaw('due_at NULLS LAST')->orderBy('serial');
            $out[$key] = ['count' => $count, 'orders' => $count === 0 ? new Collection : self::full($query)->limit($max)->get()];
        }

        return $out;
    }

    /** @return Builder<LaundryOrder> */
    public static function part(Business $business, string $key): Builder
    {
        $now = CarbonImmutable::now('Asia/Dhaka');
        [$today, $tomorrow] = [$now->toDateString(), $now->addDay()->toDateString()];
        $query = LaundryOrder::query()->withoutGlobalScope('business')->where('laundry_orders.business_id', $business->getKey());

        if ($key === 'ready') {
            return $query->where('state', LaundryOrder::READY);
        }

        $query->whereIn('state', [LaundryOrder::PLANNED, LaundryOrder::ACTIVE]);
        // Of today, but the agreed hour is over: late, as LaundryOrder::isLate() says it.
        $over = fn (Builder $q) => $q->where('due_on', $today)->whereNotNull('due_at')->where('due_at', '<', now());

        return match ($key) {
            'late' => $query->where(fn (Builder $q) => $q->where('due_on', '<', $today)->orWhere($over)),
            'today' => $query->where('due_on', $today)->whereNot($over),
            'tomorrow' => $query->where('due_on', $tomorrow),
            default => $query->where('due_on', '>', $tomorrow),
        };
    }

    /** With what a list shows, so it asks the database once. @param Builder<LaundryOrder> $query @return Builder<LaundryOrder> */
    public static function full(Builder $query): Builder
    {
        return $query->with(['operation', 'lines.garment', 'lines.work', 'pieces']);
    }

    /** Pieces that cannot be found or are spoilt, of orders that stand, the newest first; not those the customer was settled with (a claim that is closed). @return Collection<int, LaundryPiece> */
    public static function marked(Business $business, int $limit = 50): Collection
    {
        return LaundryPiece::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->whereIn('state', [LaundryPiece::MISSING, LaundryPiece::DAMAGED])
            ->whereHas('order', fn ($q) => $q->where('state', '!=', LaundryOrder::CANCELLED))
            ->whereNotExists(fn ($q) => $q->selectRaw('1')->from('laundry_claims')->whereColumn('laundry_claims.piece_id', 'laundry_pieces.id')->whereIn('laundry_claims.state', ['settled', 'refused']))->with(['order', 'garment', 'line.garment', 'line.work'])->orderByDesc('updated_at')->limit($limit)->get();
    }

    /** Ready for so many days (setting uncollected_days) and not all handed over, the oldest first. @return Builder<LaundryOrder> */
    public static function uncollected(Business $business): Builder
    {
        return self::part($business, 'ready')->where('ready_at', '<=', now()->subDays(self::days($business)))->orderBy('ready_at')->orderBy('serial');
    }

    public static function days(Business $business): int
    {
        return max(1, (int) LaundrySettings::of($business)['uncollected_days']);
    }

    /** @return array{all: int, done: int, by: array<string, int>} pieces of an order: how many are done (or handed over), and how many are where; the keys are steps, "in", "missing", "damaged" */
    public static function progress(LaundryOrder $order): array
    {
        $by = $order->pieces->reject(fn (LaundryPiece $p) => in_array($p->state, [LaundryPiece::DONE, LaundryPiece::GIVEN], true))
            ->countBy(fn (LaundryPiece $p) => $p->state === LaundryPiece::WORKING ? (string) $p->step : $p->state)->all();

        return ['all' => $order->pieces->count(), 'done' => $order->pieces->count() - array_sum($by), 'by' => $by];
    }
}
