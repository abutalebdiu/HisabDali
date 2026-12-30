<?php

namespace App\Modules\ServiceCatalog\Support;

use App\Modules\ServiceCatalog\Models\ServiceItem;

/**
 * M81.08, M81.09, M81.14 The admin's rules about money as they stand now, for a booking to keep: whoever books today pays and is charged by
 * the rules of today, however they change later. Kept in service_bookings.terms by Bookings::give(), at the booking and at every new pick.
 * Off = 0 or null. Added by hand (batch 23).
 */
final class ServiceTerms
{
    /** Nothing costs anything: bookings of before batch 23, and what a missing key means. */
    public const NONE = ['commission_bp' => 0, 'commission_base' => 'labour', 'buyer_fee_paisa' => 0, 'job_fee_paisa' => 0, 'visit_in_quote' => 0, 'cancel_paisa' => 0, 'cancel_free_hours' => 0, 'moves_max' => 2, 'moves_hours' => 2,
        // Batch 48 (M81.16): a discount agreed when it was booked, in hundredths of a percent, on the labour: that of a member (ServiceMembers). Beside it: whose membership, and the fee of the buyer it saves.
        'less_bp' => 0, 'member_id' => '', 'member_fee_paisa' => 0];

    /** @return array{commission_bp: int, commission_base: string, buyer_fee_paisa: int, job_fee_paisa: int, visit_in_quote: int, cancel_paisa: int, cancel_free_hours: int, moves_max: int, moves_hours: int} */
    public static function now(ServiceItem $item): array
    {
        $get = ServiceSettings::get(...);
        $paisa = fn (string $switch, string $key) => $get($switch) ? max(0, (int) $get($key)) : 0;

        return [
            'commission_bp' => $get('commission_on') ? max(0, min(10000, (int) ($item->category?->commission_bp ?? round((float) $get('commission_percent') * 100)))) : 0,
            'commission_base' => $get('commission_base') === 'all' ? 'all' : 'labour',
            'buyer_fee_paisa' => $paisa('buyer_fee_on', 'buyer_fee_paisa'),
            'job_fee_paisa' => $paisa('job_fee_on', 'job_fee_paisa'),
            'visit_in_quote' => (int) (bool) $get('visit_in_quote'),
            'cancel_paisa' => $paisa('cancel_fee_on', 'cancel_paisa'),
            'cancel_free_hours' => (int) $get('cancel_free_hours'),
            'moves_max' => (int) $get('moves_max'),
            'moves_hours' => (int) $get('moves_hours'),
        ];
    }
}
