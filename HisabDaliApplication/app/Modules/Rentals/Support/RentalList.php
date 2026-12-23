<?php

namespace App\Modules\Rentals\Support;

use App\Modules\Rentals\Models\Rental;
use App\Modules\Vehicles\Support\Vehicles;
use App\Support\BanglaInput;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/** M39.01 The list of rentals and what has to be done today. Reads only. Added by hand (batch 24). */
final class RentalList
{
    public const STATES = [Rental::PLANNED, Rental::ACTIVE, Rental::RETURNED, Rental::COMPLETED, Rental::CANCELLED];

    private const WITH = ['operation', 'asset', 'party'];

    /** Those that are coming by their beginning, the others the newest first. @return Builder<Rental> */
    public static function query(string $businessId, ?string $state, string $search): Builder
    {
        $query = Rental::query()->withoutGlobalScope('business')->where('rentals.business_id', $businessId)->with(self::WITH)->when($state, fn (Builder $q) => $q->where('rentals.state', $state));
        self::search($query, $search);

        return in_array($state, Rental::HOLDS, true) ? $query->orderBy($state === Rental::ACTIVE ? 'rentals.to_at' : 'rentals.from_at') : $query->orderByDesc('rentals.from_at');
    }

    /**
     * Late ones first, then what goes out and comes back today (or should
     * have gone out before), then those whose bill or money is open.
     *
     * @return array{late: Collection<int, Rental>, out: Collection<int, Rental>, in: Collection<int, Rental>, open: Collection<int, Rental>}
     */
    public static function today(string $businessId): array
    {
        $now = CarbonImmutable::now();
        $end = CarbonImmutable::now('Asia/Dhaka')->endOfDay()->utc();
        $of = fn (string $state) => Rental::query()->withoutGlobalScope('business')->where('business_id', $businessId)->where('state', $state)->with(self::WITH)->limit(100);
        $active = $of(Rental::ACTIVE)->where('to_at', '<=', $end)->orderBy('to_at')->get();
        // Called off while money of the customer is still here.
        $cancelled = Rental::query()->withoutGlobalScope('business')->where('business_id', $businessId)->where('state', Rental::CANCELLED)->whereIn('operation_id', self::withMoney($businessId))->with(self::WITH)->limit(100)->get();

        return [
            'late' => $active->filter(fn (Rental $r) => $r->to_at->lessThan($now))->values(), 'out' => $of(Rental::PLANNED)->where('from_at', '<=', $end)->orderBy('from_at')->get(),
            'in' => $active->reject(fn (Rental $r) => $r->to_at->lessThan($now))->values(), 'open' => $of(Rental::RETURNED)->orderBy('back_at')->get()->concat($cancelled),
        ];
    }

    /** How many there are of each state. @return array<string, int> */
    public static function counts(string $businessId): array
    {
        return array_replace(array_fill_keys(self::STATES, 0), Rental::query()->withoutGlobalScope('business')->where('business_id', $businessId)->groupBy('state')->selectRaw('state, count(*) as n')->pluck('n', 'state')->map(fn ($n) => (int) $n)->all());
    }

    /** Operations on which an advance or a deposit still stands. */
    private static function withMoney(string $businessId): \Illuminate\Database\Query\Builder
    {
        return DB::table('ledger_lines as l')->join('accounts as a', 'a.id', '=', 'l.account_id')->where('l.business_id', $businessId)->whereNotNull('l.operation_id')->whereIn('a.code', [RentalMoney::DUE, RentalMoney::DEPOSIT])
            ->whereIn('l.operation_id', DB::table('rentals')->where('business_id', $businessId)->where('state', Rental::CANCELLED)->select('operation_id'))
            ->groupBy('l.operation_id', 'a.code')->havingRaw('SUM(l.debit) <> SUM(l.credit)')->select('l.operation_id');
    }

    /** By number, customer, mobile or vehicle, in Bangla or English digits. */
    private static function search(Builder $query, string $term): void
    {
        if ($term === '') {
            return;
        }

        $like = fn (string $text) => '%'.addcslashes(mb_strtolower($text), '%_\\').'%';
        $digits = (string) BanglaInput::digits($term);

        $query->where(fn (Builder $q) => $q
            ->whereHas('operation', fn (Builder $o) => $o->whereRaw('lower(code) like ?', [$like($digits)]))
            ->orWhereHas('party', fn (Builder $p) => $p->whereRaw('lower(name) like ?', [$like($term)])->when(preg_match('/^\+?[\d\s\-]{4,}$/', $digits) === 1, fn (Builder $m) => $m->orWhere('mobile', 'like', '%'.ltrim((string) preg_replace('/\D/', '', $digits), '0').'%')))
            ->orWhereHas('asset', fn (Builder $a) => Vehicles::search($a, $term)));
    }
}
