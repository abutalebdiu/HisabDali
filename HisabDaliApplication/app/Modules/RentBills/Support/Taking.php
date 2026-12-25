<?php

namespace App\Modules\RentBills\Support;

use App\Models\Business;
use App\Models\Voucher;
use App\Modules\CoopSavings\Support\SheetList;
use App\Modules\MessMoney\Support\Months;
use App\Modules\Properties\Support\RentException;
use App\Modules\Properties\Support\RentSettings;
use App\Modules\RentMoney\Support\RentBooks;
use App\Modules\RentMoney\Support\RentEntries;
use App\Modules\Tenants\Models\RentTenancy;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * M55.03 Money from a tenant and its receipt. The voucher (rent_take) is the
 * receipt; for which months it was is written into it when it is made (months,
 * never sums). Added by hand (batch 34).
 */
final class Taking
{
    /**
     * @param  array<string, mixed>  $data  day, account_id, words, form_key; whole (paisa the page showed as owed: refused when it is another sum by now)
     *
     * @throws RentException changed
     */
    public static function take(RentTenancy $tenancy, int $paisa, array $data, string $userId): Voucher
    {
        return DB::transaction(function () use ($tenancy, $paisa, $data, $userId) {
            $business = Business::query()->findOrFail($tenancy->business_id);
            RentSettings::lock($business);

            if (isset($data['form_key']) && ($done = Voucher::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->where('client_uuid', strtolower((string) $data['form_key']))->first()) !== null) {
                return $done;
            }

            $account = RentBills::account($tenancy);
            isset($data['whole']) && $account['due'] !== $paisa && throw new RentException('changed', ['sum' => SheetList::sum(max(0, $account['due']))], 'form', 'rent_bills');

            return RentEntries::take($tenancy, $paisa, ['meta' => ['for' => self::covers($account, $paisa)]] + $data, $userId);
        });
    }

    /** What a sum pays: months of bills, "before" (what stood earlier) and "ahead". @param array<string, mixed> $account RentBills::account() @return list<string> */
    public static function covers(array $account, int $paisa): array
    {
        $out = [];

        if ($account['before'] > 0 && $paisa > 0) {
            $out[] = 'before';
            $paisa -= $account['before'];
        }
        foreach ($account['open'] as $o) {
            if ($paisa <= 0) {
                break;
            }

            $out[] = $o['month'];
            $paisa -= $o['left'];
        }

        $paisa > 0 && $out[] = 'ahead';

        return array_values(array_unique($out));
    }

    /** "নভেম্বর ২০২৬, ডিসেম্বর ২০২৬, আগাম" */
    public static function coveredWords(Voucher $voucher): string
    {
        return collect((array) (((array) $voucher->meta)['for'] ?? []))->map(fn ($m) => in_array($m, ['before', 'ahead'], true) ? (string) __('rent_bills.for.'.$m) : Months::label((string) $m))->implode(', ');
    }

    /** A receipt of this business. */
    public static function find(Business $business, string $id, string $type = 'rent_take'): Voucher
    {
        abort_unless(Str::isUuid($id), 404);

        return Voucher::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->where('voucher_type', $type)->with(['party', 'lines.account'])->findOrFail($id);
    }

    /** Whose it was. */
    public static function tenancyOf(Voucher $voucher): ?RentTenancy
    {
        $all = RentTenancy::query()->withoutGlobalScope('business')->where('business_id', $voucher->business_id)->where('unit_id', $voucher->asset_id)->where('party_id', $voucher->party_id)->with(['unit.house', 'party'])->orderByDesc('from_on')->get();

        return $all->firstWhere('id', ((array) $voucher->meta)['tenancy_id'] ?? null) ?? $all->first();
    }

    /** What was owed right after it (below 0: paid ahead); null for one that was taken back. */
    public static function after(Voucher $voucher, RentTenancy $tenancy): ?int
    {
        return collect(RentBooks::moves($tenancy))->firstWhere('voucher_id', (string) $voucher->getKey())['due_after'] ?? null;
    }

    /** Few words for WhatsApp or SMS about one receipt. */
    public static function text(Business $business, Voucher $voucher, RentTenancy $tenancy): string
    {
        $after = self::after($voucher, $tenancy);

        return trim((string) __('rent_bills.receipt.text', ['business' => $business->name, 'unit' => $tenancy->unit->fullLabel(), 'date' => SheetList::date(self::day($voucher)), 'sum' => SheetList::sum((int) $voucher->total_paisa), 'for' => self::coveredWords($voucher), 'number' => \App\Support\Display::digits((string) $voucher->number), 'after' => self::left($after)]));
    }

    public static function left(?int $after): string
    {
        return match (true) {
            $after === null => '',
            $after > 0 => (string) __('rent_bills.receipt.owed', ['sum' => SheetList::sum($after)]),
            $after < 0 => (string) __('rent_bills.receipt.ahead', ['sum' => SheetList::sum(-$after)]),
            default => (string) __('rent_bills.receipt.clear'),
        };
    }

    public static function day(Voucher $voucher): string
    {
        return substr((string) $voucher->getRawOriginal('voucher_date'), 0, 10);
    }
}
