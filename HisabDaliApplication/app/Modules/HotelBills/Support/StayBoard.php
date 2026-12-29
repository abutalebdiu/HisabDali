<?php

namespace App\Modules\HotelBills\Support;

use App\Models\Business;
use App\Modules\HotelStays\Models\HotelStay;
use App\Modules\HotelStays\Support\Stays;
use App\Modules\Sales\Support\SalesBook;
use Illuminate\Support\Collection;

/** M69.04 Who owes what: in the house now, left with dues, whose advance is missing, whose money is over. Worked out from the papers, never stored. Reads only. Added by hand (batch 41). */
final class StayBoard
{
    public const TABS = ['house', 'left', 'advance', 'back'];

    /**
     * @return array{rows: Collection<int, array{stay: HotelStay, money: array<string, int>, sum: int}>, sum: int}
     */
    public static function of(Business $business, string $tab): array
    {
        $stays = Stays::query($business)->with(['party', 'operation', $tab === 'back' ? 'allNights.room.type' : 'nights.room.type'])->tap(fn ($q) => match ($tab) {
            'house' => $q->where('state', HotelStay::IN)->orderBy('leave_on'),
            'advance' => $q->where('state', HotelStay::BOOKED)->orderBy('arrive_on'),
            'left' => self::uneven($q->where('state', HotelStay::OUT), $business)->orderBy('left_on'),
            default => self::uneven($q, $business)->orderByDesc('leave_on'),
        })->orderBy('id')->get();
        $money = StayMoney::figuresOf($business, $stays);
        $rows = collect();

        foreach ($stays as $stay) {
            $m = $money[(string) $stay->getKey()];
            $sum = match ($tab) {
                'advance' => self::advanceLeft($stay, $m, $business),
                'back' => $m['over'],
                default => $m['due'],
            };

            ($sum > 0 || $tab === 'house') && $rows->push(['stay' => $stay, 'money' => $m, 'sum' => $sum]);
        }

        return ['rows' => $rows, 'sum' => (int) $rows->sum('sum')];
    }

    /** What of the advance that was asked is not paid yet. @param array<string, int> $money StayMoney::figures() */
    public static function advanceLeft(HotelStay $stay, array $money, ?Business $business = null): int
    {
        return $stay->state === HotelStay::BOOKED ? max(0, StayRules::advance(StayRules::ofStay($stay, $business), $money['total']) - $money['paid']) : 0;
    }

    /** Only guests whose account is not even can owe something or have money here, or who have more than one stay: what is owed for one and what is over of another can come out even. */
    private static function uneven(mixed $query, Business $business): mixed
    {
        $uneven = array_keys(array_filter(SalesBook::receivables((string) $business->getKey()), fn (int $paisa) => $paisa !== 0));
        $many = Stays::query($business)->groupBy('party_id')->havingRaw('count(*) > 1')->select('party_id')->toBase();

        return $query->where(fn ($q) => $q->whereIn('party_id', $uneven)->orWhereIn('party_id', $many));
    }
}
