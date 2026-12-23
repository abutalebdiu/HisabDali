<?php

namespace App\Modules\SalonCustomers\Support;

use App\Models\Business;
use App\Modules\Appointments\Models\Appointment;
use App\Modules\Appointments\Support\Visits;
use App\Modules\Parties\Models\Party;
use App\Modules\SalonBills\Models\SalonBill;
use App\Modules\SalonServices\Models\SalonService;
use App\Modules\SalonServices\Models\SalonStaff;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/** M42.06 What the page of one customer shows: visits ahead, visits and bills of the past, packages, card and what they mostly take. Added by hand (batch 26). */
final class CustomerPage
{
    /** @return array{visits: int, last_day: ?string, paisa: int} */
    public static function sums(Business $business, Party $party): array
    {
        $row = Seen::sums($business)->where('party_id', $party->getKey())->first();

        return ['visits' => (int) ($row->visits ?? 0), 'last_day' => $row->last_day ?? null, 'paisa' => (int) ($row->paisa ?? 0)];
    }

    /** @return Collection<int, Appointment> */
    public static function ahead(Business $business, Party $party): Collection
    {
        return Visits::query($business)->where('party_id', $party->getKey())->whereIn('state', Appointment::OPEN)->orderBy('starts_at')->limit((int) CustomerSettings::get('visits'))->get();
    }

    /**
     * Bills and visits without a bill, the latest first; a visit with a bill
     * is the bill.
     *
     * @return Collection<int, array{day: string, bill: ?SalonBill, visit: ?Appointment}>
     */
    public static function past(Business $business, Party $party): Collection
    {
        $most = (int) CustomerSettings::get('visits');
        $bills = SalonBill::query()->withoutGlobalScope('business')->with(['voucher', 'lines.staff', 'lines.package'])->where('business_id', $business->getKey())->where('party_id', $party->getKey())
            ->where('state', SalonBill::OPEN)->orderByDesc('day')->orderByDesc('created_at')->limit($most)->get();
        $visits = Visits::query($business)->where('party_id', $party->getKey())->whereNotIn('state', Appointment::OPEN)->whereNull('salon_bill_id')->orderByDesc('starts_at')->limit($most)->get();

        return $bills->toBase()->map(fn (SalonBill $b) => ['day' => $b->day->toDateString(), 'bill' => $b, 'visit' => null])
            ->concat($visits->toBase()->map(fn (Appointment $a) => ['day' => $a->dayText(), 'bill' => null, 'visit' => $a]))
            ->sortByDesc('day')->take($most)->values();
    }

    /** The service and the staff member of most times. @return array{service: ?array{name: string, id: string, times: int}, staff: ?array{name: string, id: string, times: int}} */
    public static function mostly(Business $business, Party $party): array
    {
        $most = function (string $column, string $model, string $relation) use ($business, $party): ?array {
            $row = DB::query()->fromSub(Seen::services($business, null, (string) $party->getKey()), 's')->whereNotNull($column)->groupBy($column)->selectRaw("{$column} as id, COUNT(*) as times, MAX(day) as last_day")
                ->havingRaw('COUNT(*) > 1')->orderByDesc('times')->orderByDesc('last_day')->orderBy($column)->first();
            $found = $row === null ? null : $model::query()->withoutGlobalScope('business')->with($relation)->find($row->id);

            return $found === null ? null : ['id' => (string) $row->id, 'name' => $found instanceof SalonService ? $found->label() : $found->name, 'times' => (int) $row->times];
        };

        return ['service' => $most('service_id', SalonService::class, 'item'), 'staff' => $most('staff_id', SalonStaff::class, 'party')];
    }

    /** Packages that run, with what is left: name, name_en, ends_on, uses_left, id. @return Collection<int, object> */
    public static function packages(Business $business, Party $party): Collection
    {
        return DB::table('salon_packages as p')->join('salon_package_lines as l', 'l.package_id', '=', 'p.id')->where('p.business_id', $business->getKey())->where('p.party_id', $party->getKey())->where('p.state', 'running')
            ->groupBy('p.id', 'p.name', 'p.name_en', 'p.ends_on')->orderByRaw('p.ends_on NULLS LAST')->orderBy('p.id')->selectRaw('p.id, p.name, p.name_en, p.ends_on, SUM(l.uses - l.used - l.gone) as uses_left')->get();
    }

    /** The open card with its last day: id, number, ends_on. */
    public static function card(Business $business, Party $party): ?object
    {
        return DB::table('salon_cards as c')->leftJoin('salon_card_terms as t', fn ($j) => $j->on('t.card_id', '=', 'c.id')->where('t.state', 'running'))->where('c.business_id', $business->getKey())->where('c.party_id', $party->getKey())
            ->where('c.state', 'open')->groupBy('c.id', 'c.number')->selectRaw('c.id, c.number, MAX(t.ends_on) as ends_on')->first();
    }
}
