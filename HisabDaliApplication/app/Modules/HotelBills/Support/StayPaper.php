<?php

namespace App\Modules\HotelBills\Support;

use App\Models\Business;
use App\Models\Voucher;
use App\Models\VoucherLine;
use App\Modules\HotelStays\Models\HotelStay;
use App\Modules\HotelStays\Models\HotelStayNight;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * M69.04 The one paper for the guest: every line by its day (a night, food,
 * laundry), what was paid when, what is left, and the numbers of the common
 * bills. Made of the papers that stand; its lines come to the whole of
 * StayMoney::figures(). Reads only. Added by hand (batch 41).
 */
final class StayPaper
{
    /**
     * @return array{lines: list<array{day: string, room: ?string, words: ?string, qty: string, rate: int, paisa: int, open: bool}>, sum: int, discount: int, returned: int, vat: int, vat_top: int, total: int,
     *               money: list<array{day: string, what: string, number: string, paisa: int}>, other: int, paid: int, due: int, over: int, kept: int, back: int, numbers: list<string>}
     */
    public static function of(Business $business, HotelStay $stay): array
    {
        $figures = StayMoney::figures($stay);
        $papers = StayMoney::papers($stay)->where('status', Voucher::POSTED)->values();
        $sales = $papers->where('voucher_type', 'sale');
        $nights = HotelStayNight::query()->withoutGlobalScope('business')->where('stay_id', $stay->getKey())->where(fn ($q) => $q->whereNull('released_at')->orWhereIn('voucher_id', $sales->modelKeys()))->with('room')->orderBy('night')->orderBy('room_id')->get();
        $items = VoucherLine::query()->withoutGlobalScope('business')->whereIn('voucher_id', $sales->modelKeys())->where('line_kind', 'item')->orderBy('line_no')->get()->groupBy('voucher_id');
        $lines = [];

        foreach ($sales as $sale) {
            $rows = $items->get($sale->getKey()) ?? collect();
            $mine = $nights->where('voucher_id', (string) $sale->getKey());

            // A bill of rooms is told night by night, as long as the nights still say what was billed.
            if ($mine->isNotEmpty() && (int) $mine->sum('price_paisa') === (int) $rows->sum('amount_paisa')) {
                $lines = [...$lines, ...self::nights($mine, false)];

                continue;
            }

            foreach ($rows as $row) {
                $lines[] = ['day' => CarbonImmutable::parse($sale->voucher_date)->toDateString(), 'room' => null, 'words' => (string) $row->description, 'qty' => (string) $row->qty, 'rate' => (int) $row->rate_paisa, 'paisa' => (int) $row->amount_paisa, 'open' => false];
            }
        }

        $lines = [...$lines, ...self::nights($nights->whereNull('voucher_id'), true)];
        usort($lines, fn (array $a, array $b) => [$a['day'], $a['room'] === null ? 1 : 0] <=> [$b['day'], $b['room'] === null ? 1 : 0]);
        $sum = array_sum(array_column($lines, 'paisa'));
        $discount = (int) $items->flatten(1)->sum('discount_paisa');
        $returned = (int) $papers->where('voucher_type', 'sale_return')->sum('total_paisa');
        $money = $papers->whereIn('voucher_type', ['collection', 'hotel_agent_due', 'advance_back'])->map(fn (Voucher $v) => ['day' => CarbonImmutable::parse($v->voucher_date)->toDateString(), 'what' => (string) $v->voucher_type, 'number' => (string) $v->number, 'paisa' => ($v->voucher_type === 'advance_back' ? -1 : 1) * (int) $v->total_paisa])->values()->all();

        return ['lines' => $lines, 'sum' => $sum, 'discount' => $discount, 'returned' => $returned, 'vat' => $figures['vat'], 'vat_top' => $figures['total'] + $returned + $discount - $sum, 'total' => $figures['total'], 'money' => $money,
            // Money that somebody set against these bills on a common page, or gave back there.
            'other' => $figures['paid'] - (array_sum(array_column($money, 'paisa')) - $figures['kept']), 'paid' => $figures['paid'], 'due' => $figures['due'], 'over' => $figures['over'], 'kept' => $figures['kept'], 'back' => $figures['back'],
            'numbers' => $sales->pluck('number')->map(fn ($n) => (string) $n)->values()->all()];
    }

    /** @param Collection<int, HotelStayNight> $nights @return list<array{day: string, room: ?string, words: ?string, qty: string, rate: int, paisa: int, open: bool}> */
    private static function nights(Collection $nights, bool $open): array
    {
        return $nights->filter(fn (HotelStayNight $n) => $n->price_paisa > 0)->map(fn (HotelStayNight $n) => ['day' => $n->night->toDateString(), 'room' => (string) $n->room?->number, 'words' => null, 'qty' => '1', 'rate' => $n->price_paisa, 'paisa' => $n->price_paisa, 'open' => $open])->values()->all();
    }
}
