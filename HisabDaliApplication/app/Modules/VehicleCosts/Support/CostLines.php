<?php

namespace App\Modules\VehicleCosts\Support;

use App\Models\Asset;
use App\Models\Business;
use App\Modules\Ledger\Support\ChartTemplates;
use App\Modules\VehicleCosts\Models\VehicleJob;
use App\Modules\Vouchers\Support\VoucherAccess;
use App\Modules\Vouchers\Support\Vouchers;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * M37.05 Every cost of one vehicle in time order, whatever page wrote it.
 * An entry and its reversal are both left out when both fall in the days
 * shown; when only one does (a closed month), it stays, so that the lines
 * always add up to the sum above them. Reads only. Added by hand (batch 24).
 */
final class CostLines
{
    /** @return LengthAwarePaginator<int, array<string, mixed>> rows as shape() makes them */
    public static function page(Business $business, Asset $vehicle, string $from, string $to, int $each): LengthAwarePaginator
    {
        $page = self::query($business, $vehicle, $from, $to)->paginate($each)->withQueryString();

        return $page->setCollection(self::shape($business, $page->getCollection()));
    }

    /** @return Collection<int, array<string, mixed>> */
    public static function all(Business $business, Asset $vehicle, string $from, string $to, int $most): Collection
    {
        return self::shape($business, self::query($business, $vehicle, $from, $to)->limit($most)->get());
    }

    private static function query(Business $business, Asset $vehicle, string $from, string $to): Builder
    {
        return VehicleMoney::base($business, $from, $to)->where('ll.asset_id', $vehicle->getKey())->where('a.account_type', 'expense')
            ->whereNotExists(fn (Builder $q) => $q->selectRaw('1')->from('ledger_entries as o')->whereColumn('o.business_id', 'e.business_id')->whereBetween('o.entry_date', [$from, $to])
                ->where(fn (Builder $w) => $w->whereColumn('o.reverses_entry_id', 'e.id')->orWhereColumn('o.id', 'e.reverses_entry_id')))
            ->groupByRaw('1, 2, 3, 4, 5, 6, 7, 8, 9, 10, 11, 12')
            ->selectRaw('ll.entry_date as day, e.id as entry_id, e.posted_at, e.reverses_entry_id is not null as back, v.id as voucher_id, v.voucher_type, v.number, v.notes, a.id as account_id, a.code, a.name_bn, a.name_en, bool_or('.VehicleMoney::isRepair().') as repair, bool_or('.VehicleMoney::isFuel().') as fuel, sum(ll.debit) - sum(ll.credit) as net', [...VehicleMoney::repairBindings($business), (string) $business->getKey()])
            ->orderByDesc('ll.entry_date')->orderByDesc('e.posted_at')->orderBy('a.code');
    }

    /** @param Collection<int, object> $rows @return Collection<int, array<string, mixed>> */
    private static function shape(Business $business, Collection $rows): Collection
    {
        $ids = $rows->pluck('voucher_id')->filter()->unique()->values()->all();
        $words = $ids === [] ? collect() : DB::table('voucher_lines')->whereIn('voucher_id', $ids)->where('line_kind', 'account')->whereNotNull('description')->groupBy('voucher_id', 'account_id')
            ->selectRaw("voucher_id, account_id, string_agg(description, ', ' order by line_no) as said")->get()->mapWithKeys(fn (object $r) => [$r->voucher_id.'|'.$r->account_id => $r->said]);
        $jobs = $ids === [] ? [] : VehicleJob::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())
            ->where(fn ($q) => $q->whereIn('expense_voucher_id', $ids)->orWhereIn('parts_voucher_id', $ids))->get(['id', 'title', 'expense_voucher_id', 'parts_voucher_id'])
            ->flatMap(fn (VehicleJob $j) => array_fill_keys(array_filter([(string) $j->expense_voucher_id, (string) $j->parts_voucher_id]), $j))->all();
        $template = ChartTemplates::templateFor($business->type);

        return $rows->map(function (object $r) use ($words, $jobs, $template) {
            $job = $jobs[(string) $r->voucher_id] ?? null;

            return [
                'day' => substr((string) $r->day, 0, 10), 'back' => (bool) $r->back, 'paisa' => (int) $r->net, 'kind' => VehicleMoney::kind('cost', (string) $r->code, $r->name_bn.' '.$r->name_en, '', (bool) $r->repair, $template, (bool) $r->fuel),
                'heading' => (string) (app()->getLocale() === 'en' ? $r->name_en : $r->name_bn), 'what' => $r->voucher_type === null ? '' : Vouchers::label((string) $r->voucher_type), 'number' => (string) $r->number,
                'said' => $job !== null ? $job->title : (string) ($words[$r->voucher_id.'|'.$r->account_id] ?? $r->notes ?? ''), 'job' => $job?->getKey(),
                'voucher' => $r->voucher_id !== null && VoucherAccess::canView((string) $r->voucher_type) ? (string) $r->voucher_id : null,
            ];
        });
    }
}
