<?php

namespace App\Modules\ServiceOffices\Support;

use App\Models\User;
use App\Modules\Ledger\Support\Money;
use App\Modules\Reports\Support\ReportExport;
use App\Modules\Reports\Support\ReportPeriod;
use App\Modules\ServiceBills\Models\ServiceBill;
use App\Modules\ServiceOffices\Models\OfficeEntry;
use App\Modules\ServiceOffices\Models\ServiceOffice;
use App\Support\Audit\Audit;
use App\Support\Display;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Symfony\Component\HttpFoundation\Response;

/** M81.16 "মাস শেষের হিসাব": the bills of an office in a month, by place, provider and who asked; the same rows for the page, the paper and Excel. Reads only. Added by hand (batch 48). */
final class OfficeBills
{
    /**
     * @param  array{month: ?string, place: ?string, provider: ?string, person: ?string, open: bool}  $ask  month "2026-12", or null for all; open: only those with something left
     * @return array{rows: Collection<int, ServiceBill>, total: int, paid: int, off: int, left: int, more: bool, places: Collection<int, array<string, mixed>>, providers: Collection<int, array<string, mixed>>, ask: array<string, mixed>}
     */
    public static function of(ServiceOffice $office, array $ask): array
    {
        $most = (int) OfficeRules::get('bills_max');
        $query = ServiceBill::query()->with(['booking.officePlace', 'booking.officeAsker', 'booking.item'])->where('total_paisa', '>', 0)->whereHas('booking', fn ($q) => $q->where('service_office_id', $office->getKey())
            ->when($ask['place'], fn ($b) => $b->where('office_place_id', $ask['place']))->when($ask['person'], fn ($b) => $b->where('office_asked_by', $ask['person'])))
            ->when($ask['provider'], fn ($q) => $q->where('business_id', $ask['provider']))
            ->when($ask['open'], fn ($q) => $q->whereIn('state', ServiceBill::OPEN));

        if ($ask['month'] !== null) {
            $from = CarbonImmutable::parse($ask['month'].'-01', 'Asia/Dhaka');
            $query->where('issued_at', '>=', $from->utc())->where('issued_at', '<', $from->addMonth()->utc());
        }

        $rows = $query->orderBy('issued_at')->orderBy('id')->limit($most + 1)->get();
        $more = $rows->count() > $most;
        $rows = $rows->take($most);
        $sum = fn (Collection $g) => ['count' => $g->count(), 'total' => (int) $g->sum('total_paisa'), 'left' => (int) $g->sum(fn (ServiceBill $b) => $b->left())];

        return ['rows' => $rows, 'total' => (int) $rows->sum('total_paisa'), 'paid' => (int) $rows->sum('paid_paisa'), 'off' => (int) $rows->sum('let_off_paisa'), 'left' => (int) $rows->sum(fn (ServiceBill $b) => $b->left()), 'more' => $more,
            'places' => $rows->groupBy(fn (ServiceBill $b) => (string) $b->booking->office_place_id)->map(fn (Collection $g) => ['name' => (string) ($g->first()->booking->officePlace?->label ?? '-')] + $sum($g))->sortByDesc('total')->values(),
            'providers' => $rows->groupBy(fn (ServiceBill $b) => (string) $b->business_id)->map(fn (Collection $g) => ['name' => (string) $g->first()->provider_name] + $sum($g))->sortByDesc('total')->values(), 'ask' => $ask];
    }

    /** What the filters can offer: only what this office has. @return array{months: list<string>, providers: array<string, string>, people: array<string, string>, places: array<string, string>} */
    public static function choices(ServiceOffice $office): array
    {
        $bills = ServiceBill::query()->whereHas('booking', fn ($q) => $q->where('service_office_id', $office->getKey()));
        $first = (clone $bills)->min('issued_at');
        $months = [];

        for ($m = CarbonImmutable::now('Asia/Dhaka')->startOfMonth(), $end = $first === null ? $m : CarbonImmutable::parse($first, 'UTC')->timezone('Asia/Dhaka')->startOfMonth(); $m->gte($end) && count($months) < 36; $m = $m->subMonth()) {
            $months[] = $m->format('Y-m');
        }

        return ['months' => $months,
            'providers' => (clone $bills)->whereNotNull('business_id')->orderBy('issued_at')->pluck('provider_name', 'business_id')->all(),
            'people' => User::query()->whereIn('id', \App\Modules\ServiceBookings\Models\ServiceBooking::query()->where('service_office_id', $office->getKey())->whereNotNull('office_asked_by')->select('office_asked_by'))->orderBy('name')->pluck('name', 'id')->all(),
            'places' => $office->places()->pluck('label', 'id')->all()];
    }

    /** "ডিসেম্বর ২০২৬" */
    public static function month(?string $month): string
    {
        return $month === null ? (string) __('service_offices.bills.all_months') : __('service_offices.months.'.(int) substr($month, 5)).' '.Display::digits(substr($month, 0, 4));
    }

    /** Expenses already in the own books. @param Collection<int, ServiceBill> $bills @return array<string, OfficeEntry> by bill */
    public static function entries(Collection $bills): array
    {
        return OfficeEntry::query()->with('voucher')->whereIn('service_bill_id', $bills->modelKeys())->get()->filter(fn (OfficeEntry $e) => $e->stands())->keyBy(fn (OfficeEntry $e) => (string) $e->service_bill_id)->all();
    }

    /** @param array<string, mixed> $doc what of() gave */
    public static function excel(ServiceOffice $office, User $user, array $doc): Response
    {
        $t = fn (string $k) => (string) __('service_offices.bills.'.$k);
        $columns = [];

        foreach (['date' => null, 'number' => null, 'booking' => null, 'service' => null, 'place' => null, 'provider' => null, 'person' => null, 'reference' => null, 'pay_by' => null, 'total' => 'money', 'paid' => 'money', 'off' => 'money', 'left' => 'money'] as $key => $format) {
            $columns[] = ['key' => $key, 'label' => $t('columns.'.$key)] + ($format === null ? [] : ['money' => true, 'align' => 'right']);
        }

        $money = fn (int $paisa) => Money::toTaka($paisa);
        $rows = $doc['rows']->map(fn (ServiceBill $b) => ['date' => (string) Display::date($b->issued_at->copy()->timezone('Asia/Dhaka')), 'number' => $b->number, 'booking' => $b->booking->number, 'service' => $b->booking->words(), 'place' => (string) $b->booking->officePlace?->label,
            'provider' => $b->provider_name, 'person' => (string) $b->booking->officeAsker?->name, 'reference' => (string) $b->booking->office_reference, 'pay_by' => $b->pay_by === null ? '' : (string) Display::date($b->pay_by),
            'total' => $money($b->total_paisa), 'paid' => $money($b->paid_paisa), 'off' => $money($b->let_off_paisa), 'left' => $money($b->left())])->all();
        $month = $doc['ask']['month'];
        $from = CarbonImmutable::parse(($month ?? substr((string) ($doc['rows']->first()?->issued_at?->copy()->timezone('Asia/Dhaka')->toDateString() ?? now('Asia/Dhaka')->toDateString()), 0, 7)).'-01', 'Asia/Dhaka');
        $until = $month === null ? CarbonImmutable::now('Asia/Dhaka') : $from->endOfMonth();
        Audit::record('commerce.service_office.exported', $office, summary: __('service_offices.audit.exported', ['office' => $office->name], 'bn'), meta: ['rows' => count($rows), 'month' => $month], business: false);

        return ReportExport::excel(['business' => $office, 'user' => $user, 'title' => $t('paper').($office->bin ? ', BIN '.$office->bin : ''), 'period' => ReportPeriod::make('custom', $from->toDateString(), $until->toDateString()), 'filters' => [], 'money' => true, 'columns' => $columns, 'rows' => $rows,
            'totals' => ['date' => $t('sum'), 'total' => $money($doc['total']), 'paid' => $money($doc['paid']), 'off' => $money($doc['off']), 'left' => $money($doc['left'])]], 'office_bills_'.($month ?? 'all').'.xlsx');
    }
}
