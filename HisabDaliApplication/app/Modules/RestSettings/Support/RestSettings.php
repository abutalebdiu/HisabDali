<?php

namespace App\Modules\RestSettings\Support;

use App\Models\Business;
use App\Modules\Ledger\Support\Money;
use App\Modules\RestBills\Support\ServiceCharge;
use App\Modules\Stock\Support\Num;
use App\Modules\Vat\Models\VatRate;
use App\Modules\Vat\Support\VatBook;
use App\Modules\Vat\Support\VatRates;
use App\Modules\Vat\Support\VatSettings;
use App\Support\Audit\Audit;
use Illuminate\Support\Facades\DB;

/**
 * M82.05 VAT and service charge of a restaurant: all of it is the owner's own
 * choice (his decision of 13 Dec 2026); nothing is proposed and nothing is
 * charged until he has chosen. The service charge is kept in
 * businesses.settings "rest_bills"; VAT has one truth, the settings of M13.18
 * (VatSettings, VatRates), which this class writes too: only the percent he
 * types becomes a rate, never the list of usual rates. A change holds for
 * bills made from then on. Added by hand (batch 46).
 */
final class RestSettings
{
    public const KINDS = ['none', 'fixed', 'percent'];

    /** Kinds of orders (RestOrders). */
    public const ORDERS = ['table', 'parcel', 'delivery'];

    private const START = [
        // He has said yes or no about VAT and service charge on this page.
        'asked' => false,
        'service_kind' => 'none',
        // Paisa for an order, or hundredths of a percent.
        'service_figure' => 0,
        'service_on' => ['table'],
        // Does VAT fall on the service charge too? null = he has not said.
        'service_vat' => null,
        // The row of the product list the charge is billed with (ServiceCharge).
        'service_item_id' => null,
    ];

    /** @return array{asked: bool, service_kind: string, service_figure: int, service_on: list<string>, service_vat: ?bool, service_item_id: ?string} */
    public static function of(Business $business): array
    {
        return array_replace(self::START, array_intersect_key((array) (($business->settings ?? [])['rest_bills'] ?? []), self::START));
    }

    /**
     * VAT as the common settings have it.
     *
     * @return array{on: bool, percent: ?string, inside: bool, bin: ?string, registered: bool}
     */
    public static function vat(Business $business): array
    {
        $own = VatSettings::own($business);
        $rate = VatBook::defaultRate($business);

        return ['on' => VatBook::enabled($business), 'percent' => $rate === null ? null : rtrim(rtrim((string) $rate->percent, '0'), '.'), 'inside' => $own['prices_include_vat'], 'bin' => VatSettings::bin($business), 'registered' => VatSettings::canEnable($own['registration'])];
    }

    /** Has he said whether VAT and a service charge apply? (first step of the dashboard) */
    public static function answered(Business $business): bool
    {
        return self::of($business)['asked'];
    }

    /** Both are on for this kind of order, and he has not said whether VAT falls on the charge. */
    public static function open(Business $business, string $orderKind): bool
    {
        $own = self::of($business);

        return $own['service_kind'] !== 'none' && in_array($orderKind, $own['service_on'], true) && $own['service_vat'] === null && VatBook::enabled($business);
    }

    /** "১০%" or "৳৫০.০০ প্রতি অর্ডারে", or null when there is none. */
    public static function serviceText(string $kind, int $figure): ?string
    {
        return match ($kind) {
            'percent' => __('rest_settings.percent_of_food', ['n' => \App\Support\Display::number(self::percentText($figure))]),
            'fixed' => __('rest_settings.fixed_of_order', ['sum' => Money::show($figure)]),
            default => null,
        };
    }

    /** 1050 → "10.5" */
    public static function percentText(int $hundredths): string
    {
        return rtrim(rtrim(number_format($hundredths / 100, 2, '.', ''), '0'), '.');
    }

    /**
     * What the page sends, checked by RestSettingsRequest.
     *
     * @param  array{vat: bool, percent?: ?string, inside?: bool, bin?: ?string, service_kind: string, service_fixed?: ?string, service_percent?: ?string, service_on?: list<string>, service_vat?: ?bool}  $data
     */
    public static function save(Business $business, array $data, string $userId): void
    {
        DB::transaction(function () use ($business, $data, $userId) {
            $row = Business::query()->whereKey($business->getKey())->lockForUpdate()->firstOrFail();
            $old = self::of($row);
            $kind = $data['service_kind'];
            $new = [
                'asked' => true, 'service_kind' => $kind,
                'service_figure' => match ($kind) {
                    'fixed' => Money::toPaisa(Num::format(Num::parse((string) $data['service_fixed'], 2), 2)),
                    'percent' => Num::parse((string) $data['service_percent'], 2),
                    default => 0,
                },
                'service_on' => array_values(array_intersect(self::ORDERS, $data['service_on'] ?? [])) ?: self::START['service_on'],
                'service_vat' => $data['vat'] && $kind !== 'none' ? $data['service_vat'] : $old['service_vat'],
            ] + $old;
            $row->forceFill(['settings' => ['rest_bills' => $new] + (array) ($row->settings ?? [])])->save();

            self::saveVat($row, $data, $userId);

            if ($kind !== 'none') {
                ServiceCharge::settle($row, $userId);
            }

            $loud = fn (array $s) => array_diff_key($s, ['service_item_id' => 1, 'asked' => 1]);
            $changes = Audit::compare($loud($old), $loud(self::of($row)));

            if ($changes !== [] || ! $old['asked']) {
                Audit::record('service.restaurant.settings', $row, summary: __('rest_settings.audit.saved', ['what' => __('rest_settings.kinds.'.$kind, [], 'bn')], 'bn'), changes: $changes, business: $row);
            }

            $business->setRawAttributes($row->getAttributes(), true);
        });
    }

    /** Written by ServiceCharge when it makes its row of the product list; the business is locked by the caller. */
    public static function keepItem(Business $row, string $itemId): void
    {
        $row->forceFill(['settings' => ['rest_bills' => ['service_item_id' => $itemId] + self::of($row)] + (array) ($row->settings ?? [])])->save();
    }

    /** The one truth of M13.18. "No" only switches it off; the rate and the BIN stay where they are. */
    private static function saveVat(Business $row, array $data, string $userId): void
    {
        $own = VatSettings::own($row);

        if (! $data['vat']) {
            $own['enabled'] && VatSettings::store($row, ['enabled' => false], VatSettings::bin($row));

            return;
        }

        $rate = self::rate($row, Num::parse((string) $data['percent'], 2));
        $want = ['enabled' => true, 'registration' => VatSettings::canEnable($own['registration']) ? $own['registration'] : (string) ((array) VatSettings::get('can_enable'))[0], 'prices_include_vat' => (bool) ($data['inside'] ?? false), 'default_rate_id' => (string) $rate->getKey()];

        if (array_replace($own, $want) !== $own || VatSettings::bin($row) !== ($data['bin'] ?? null)) {
            VatSettings::store($row, $want, $data['bin'] ?? null);
        }
    }

    /** His own rate: the one in use when it says so already, another active one of this percent, or a new one. */
    private static function rate(Business $row, int $hundredths): VatRate
    {
        $default = VatBook::defaultRate($row);

        if ($default !== null && $default->hundredths() === $hundredths) {
            return $default;
        }

        $percent = Num::format($hundredths, 2);
        $have = VatRate::query()->withoutGlobalScope('business')->where('business_id', $row->getKey())->where('active', true)->where('percent', $percent)->orderBy('created_at')->first();

        if ($have !== null) {
            return $have;
        }

        // The kind says only that VAT is charged; on the page of the rates he can call it a reduced one.
        return self::newRate($row, (string) __('rest_settings.rate_name', ['n' => strtr(self::percentText($hundredths), array_combine(range(0, 9), ['০', '১', '২', '৩', '৪', '৫', '৬', '৭', '৮', '৯']))], 'bn'), 'standard', $percent);
    }

    /** A rate of this business with a name nobody has yet. */
    public static function newRate(Business $row, string $name, string $kind, string $percent): VatRate
    {
        $taken = VatRate::query()->withoutGlobalScope('business')->where('business_id', $row->getKey())->pluck('name')->all();
        $free = $name;

        for ($n = 2; in_array($free, $taken, true); $n++) {
            $free = $name.' ('.$n.')';
        }

        $rate = new VatRate(['name' => mb_substr($free, 0, 60), 'kind' => $kind, 'percent' => $percent, 'notes' => null, 'active' => true]);
        $rate->business_id = (string) $row->getKey();
        $rate->save();
        Audit::record('core.ledger.vat.rate_added', $rate, summary: __('rest_settings.audit.rate', ['name' => $rate->name], 'bn'), business: $row);

        return $rate;
    }
}
