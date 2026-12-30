<?php

namespace App\Modules\RestOrders\Support;

use App\Models\Business;
use App\Support\Audit\Audit;
use App\Support\Display;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/** M82.02 What a restaurant sets for its orders and slips, kept as businesses.settings "rest_orders", and fixed limits (config hisabdali.rest_orders may change them). VAT and the service charge are App\Modules\RestSettings. Added by hand (batch 46). */
final class OrderSettings
{
    private const START = [
        // A delivery is not taken without a customer.
        'delivery_customer' => false,
        // After "send to the kitchen" the slip opens to print and asks the printer by itself.
        'print_slip' => false,
        'slip_paper' => '80',
    ];

    public const PAPERS = ['58', '80'];

    private const FIXED = [
        'tables_max' => 300,
        'waiters_max' => 200,
        // At one press.
        'many_max' => 100,
        // One line, one order.
        'qty_max' => 999,
        'lines_max' => 100,
        'guests_max' => 500,
        // The kitchen page reads itself again after so many seconds.
        'kitchen_seconds' => 20,
        'kitchen_cards' => 60,
        'per_page' => 40,
    ];

    public static function get(string $key): mixed
    {
        return config('hisabdali.rest_orders.'.$key) ?? self::FIXED[$key] ?? null;
    }

    /** @return array{delivery_customer: bool, print_slip: bool, slip_paper: string} */
    public static function of(Business $business): array
    {
        return array_replace(self::START, array_intersect_key((array) (($business->settings ?? [])['rest_orders'] ?? []), self::START));
    }

    /** @param array<string, mixed> $values */
    public static function save(Business $business, array $values): void
    {
        DB::transaction(function () use ($business, $values) {
            $row = Business::query()->whereKey($business->getKey())->lockForUpdate()->firstOrFail();
            $old = self::of($row);
            $new = array_replace($old, array_intersect_key($values, $old));
            $changes = Audit::compare($old, $new);

            if ($changes === []) {
                return;
            }

            $row->forceFill(['settings' => ['rest_orders' => $new] + (array) ($row->settings ?? [])])->save();
            $business->setRawAttributes($row->getAttributes(), true);
            Audit::record('service.restaurant.order.settings', $row, summary: __('rest_orders.audit.settings', ['n' => Display::number(count($changes))], 'bn'), changes: $changes, business: $row);
        });
    }

    public static function today(): string
    {
        return CarbonImmutable::now('Asia/Dhaka')->toDateString();
    }
}
