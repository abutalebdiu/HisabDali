<?php

namespace App\Modules\ServiceBooks\Support;

use App\Models\Business;
use App\Modules\Commission\Models\SellerLedgerEntry;
use App\Modules\OnlinePayments\Models\PaymentHold;
use App\Modules\ServiceBills\Models\ServiceBill;
use App\Modules\ServiceBookings\Models\ServiceBooking;
use App\Modules\ServiceBookings\Support\BookingRules;
use App\Modules\ServiceBooks\Models\BookEntry;
use App\Modules\ServiceBooks\Models\JobBook;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * M81.11 The figures of the page "income and dues" and of the list of jobs,
 * always of one business and always read from the bills, the payments and the
 * ledger, never kept. Months and days as in Bangladesh. Added by hand
 * (batch 23).
 */
final class ServiceMoney
{
    /** The month of a page: never one to come. @return CarbonImmutable its first day */
    public static function month(?string $month): CarbonImmutable
    {
        $now = CarbonImmutable::now('Asia/Dhaka')->startOfMonth();
        $asked = preg_match('/^20\d{2}-(0[1-9]|1[0-2])$/', (string) $month) ? CarbonImmutable::parse($month.'-01', 'Asia/Dhaka') : $now;

        return $asked->min($now);
    }

    /**
     * What the month brought. own: the bills without the buyer's fee, which is HisabDali's; share: what HisabDali gets of it (commission,
     * VAT on it, fee of a job, the month's fee); stays: own less what was let off less share.
     *
     * @return array{jobs: int, cancels: int, own: int, buyer_fee: int, let_off: int, commission: int, vat: int, job_fee: int, monthly_fee: int, share: int, stays: int, taken: array<string, int>, taken_all: int}
     */
    public static function figures(Business $business, CarbonImmutable $month): array
    {
        $row = self::bills($business, $month)->selectRaw("count(*) filter (where kind = 'work') as jobs, count(*) filter (where kind = 'cancel') as cancels, coalesce(sum(total_paisa - service_fee_paisa), 0) as own,
            coalesce(sum(service_fee_paisa), 0) as buyer_fee, coalesce(sum(let_off_paisa), 0) as let_off, coalesce(sum(commission_paisa), 0) as commission, coalesce(sum(vat_paisa), 0) as vat, coalesce(sum(job_fee_paisa), 0) as job_fee")->first();
        $out = array_map('intval', (array) $row);
        $taken = DB::table('service_bill_payments as p')->join('service_bills as b', 'b.id', '=', 'p.service_bill_id')->where('b.business_id', $business->getKey())->whereNull('p.undone_at')
            ->whereBetween('p.taken_at', self::span($month))->groupBy('p.method')->selectRaw('p.method, sum(p.amount_paisa) as paisa')->pluck('paisa', 'method')->map(fn ($p) => (int) $p)->all();
        $monthly = (int) SellerLedgerEntry::query()->where('business_id', $business->getKey())->where('kind', SellerLedgerEntry::MONTHLY_FEE)->whereBetween('created_at', self::span($month))->sum('amount_paisa');
        $share = $out['commission'] + $out['vat'] + $out['job_fee'] + $monthly;

        return $out + ['monthly_fee' => $monthly, 'share' => $share, 'stays' => $out['own'] - $out['let_off'] - $share, 'taken' => $taken, 'taken_all' => array_sum($taken)];
    }

    /** The month by service, the biggest first. @return Collection<int, object{name: array<string, string>, jobs: int, own: int, share: int}> */
    public static function byService(Business $business, CarbonImmutable $month): Collection
    {
        return self::bills($business, $month)->join('service_bookings as k', 'k.id', '=', 'service_bills.service_booking_id')->groupByRaw('k.service_item_id, k.service_name::text')
            ->selectRaw('k.service_name::text as name, count(*) as jobs, sum(service_bills.total_paisa - service_bills.service_fee_paisa) as own, sum(service_bills.commission_paisa + service_bills.vat_paisa + service_bills.job_fee_paisa) as share')
            ->orderByDesc('own')->orderByRaw('k.service_name::text')->get()
            ->map(fn (object $r) => (object) ['name' => (array) json_decode((string) $r->name, true), 'jobs' => (int) $r->jobs, 'own' => (int) $r->own, 'share' => (int) $r->share]);
    }

    /** What buyers still owe, of any month, the oldest first. @return array{count: int, paisa: int, bills: Collection<int, ServiceBill>} */
    public static function owed(Business $business, int $limit = 50): array
    {
        $open = fn () => ServiceBill::query()->where('business_id', $business->getKey())->whereIn('state', ServiceBill::OPEN);
        $sum = $open()->toBase()->selectRaw('count(*) as n, coalesce(sum(total_paisa - paid_paisa - let_off_paisa), 0) as paisa')->first();

        return ['count' => (int) $sum->n, 'paisa' => (int) $sum->paisa, 'bills' => $open()->with('booking')->orderBy('issued_at')->orderBy('id')->limit($limit)->get()];
    }

    /** Money buyers paid online that the payment company still holds: before what HisabDali keeps of it. */
    public static function onTheWay(Business $business): int
    {
        return (int) PaymentHold::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->whereNotNull('service_bill_id')->where('state', PaymentHold::HELD)->toBase()->selectRaw('coalesce(sum(amount_paisa - refund_paisa), 0) as p')->value('p');
    }

    /** Bookings of which something is not in the books and nobody has seen to it. */
    public static function troubled(Business $business): Collection
    {
        return JobBook::query()->where('business_id', $business->getKey())->whereHas('entries', fn (Builder $q) => $q->where('state', BookEntry::PROBLEM))->with('booking')->orderByDesc('updated_at')->limit(20)->get();
    }

    // ---------------------------------------------------------------- jobs

    /** The list of job cards. @param array{state?: ?string, q?: ?string} $filters */
    public static function jobs(Business $business, array $filters): LengthAwarePaginator
    {
        $words = trim((string) ($filters['q'] ?? ''));
        $like = '%'.addcslashes(mb_strtolower($words), '%_\\').'%';

        return JobBook::query()->where('service_job_books.business_id', $business->getKey())->whereNotNull('operation_id')->with(['booking', 'operation'])
            ->when($filters['state'] ?? null, fn (Builder $q, string $state) => $q->where('service_job_books.state', $state))
            ->when($words !== '', fn (Builder $q) => $q->where(fn (Builder $w) => $w->whereHas('booking', fn (Builder $b) => $b->whereRaw('lower(number) like ?', [$like])->orWhereRaw('lower(service_name::text) like ?', [$like])
                ->orWhere(fn (Builder $n) => $n->whereColumn('service_bookings.business_id', 'service_job_books.business_id')->whereRaw('lower(buyer_name) like ?', [$like])
                    // The name shows only as long as on the page of the booking (ServiceBooking::contactOpen).
                    ->where(fn (Builder $c) => $c->whereIn('service_bookings.state', ServiceBooking::GOING_ON)->orWhereRaw('service_bookings.done_at >= ?::timestamp - make_interval(days => greatest(?::int, service_bookings.warranty_days))', [now(), (int) BookingRules::get('contact_days')]))))
                ->orWhereHas('operation', fn (Builder $o) => $o->whereRaw('lower(code) like ?', [$like]))))
            ->join('service_bookings as day', 'day.id', '=', 'service_job_books.service_booking_id')->select('service_job_books.*')
            ->orderByDesc('day.day')->orderByDesc('day.slot')->orderBy('service_job_books.id')->paginate((int) BooksSettings::get('per_page'))->withQueryString();
    }

    /**
     * What jobs brought in and cost, from the ledger by job card: income less what was let off, and every cost written against it.
     *
     * @param  iterable<string>  $operationIds
     * @return array<string, array{income: int, cost: int, profit: int}> by operation id; one without entries is not in it
     */
    public static function results(Business $business, iterable $operationIds): array
    {
        $ids = collect($operationIds)->filter()->values()->all();

        return $ids === [] ? [] : DB::table('ledger_lines as l')->join('accounts as a', 'a.id', '=', 'l.account_id')->where('l.business_id', $business->getKey())->whereIn('l.operation_id', $ids)->whereIn('a.account_type', ['income', 'expense'])
            ->groupBy('l.operation_id')->selectRaw("l.operation_id, coalesce(sum(l.credit - l.debit) filter (where a.account_type = 'income'), 0) as income, coalesce(sum(l.debit - l.credit) filter (where a.account_type = 'expense'), 0) as cost")->get()
            ->mapWithKeys(fn (object $r) => [(string) $r->operation_id => ['income' => (int) $r->income, 'cost' => (int) $r->cost, 'profit' => (int) $r->income - (int) $r->cost]])->all();
    }

    /** What HisabDali gets of each of these bookings. @param iterable<string> $bookingIds @return array<string, int> by booking id */
    public static function shares(Business $business, iterable $bookingIds): array
    {
        return ServiceBill::query()->where('business_id', $business->getKey())->whereIn('service_booking_id', collect($bookingIds)->all())->groupBy('service_booking_id')->selectRaw('service_booking_id, sum(commission_paisa + vat_paisa + job_fee_paisa) as share')
            ->toBase()->pluck('share', 'service_booking_id')->map(fn ($s) => (int) $s)->all();
    }

    private static function bills(Business $business, CarbonImmutable $month): \Illuminate\Database\Query\Builder
    {
        return ServiceBill::query()->where('service_bills.business_id', $business->getKey())->whereBetween('service_bills.issued_at', self::span($month))->toBase();
    }

    /** @return array{0: CarbonImmutable, 1: CarbonImmutable} */
    private static function span(CarbonImmutable $month): array
    {
        return [$month->startOfMonth()->utc(), $month->endOfMonth()->utc()];
    }
}
