<?php

namespace App\Modules\HotelBills\Support;

use App\Models\Business;
use App\Models\Voucher;
use App\Modules\HotelStays\Models\HotelStay;
use App\Modules\Sales\Support\SalesBook;
use Illuminate\Support\Str;

/** M69.04 What the part "money" on the page of a booking shows (hotel_bills::partials.stay). Added by hand (batch 41). */
final class StayPage
{
    /** @return array<string, mixed> */
    public static function of(HotelStay $stay): array
    {
        $business = Business::query()->findOrFail($stay->business_id);
        $money = StayMoney::figures($stay);
        $papers = StayMoney::papers($stay);

        return ['money' => $money, 'papers' => $papers, 'charges' => $papers->filter(fn (Voucher $v) => $v->voucher_type === 'sale' && $v->status === Voucher::POSTED && $v->metaValue('hotel_kind') === StayMoney::CHARGE)->values(),
            'advance' => StayBoard::advanceLeft($stay, $money, $business), 'open_nights' => $stay->state === HotelStay::IN ? StayMoney::openNights($stay)->filter(fn ($n) => $n->night->toDateString() < HotelStay::today())->count() : 0,
            'accounts' => SalesBook::paymentAccounts($business), 'cash' => (string) SalesBook::cashAccountId($business), 'key' => is_string(old('form_key')) ? old('form_key') : (string) Str::uuid()];
    }
}
