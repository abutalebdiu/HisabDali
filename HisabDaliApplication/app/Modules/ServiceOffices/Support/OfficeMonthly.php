<?php

namespace App\Modules\ServiceOffices\Support;

use App\Models\User;
use App\Modules\Ledger\Support\Money;
use App\Modules\ServiceBills\Models\ServiceBill;
use App\Modules\ServiceBookings\Models\BookingAsk;
use App\Modules\ServiceBookings\Models\ServiceBooking;
use App\Modules\ServiceOffices\Models\OfficeTerm;
use App\Modules\ServiceOffices\Models\ServiceOffice;
use App\Support\Audit\Audit;
use App\Support\Display;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/**
 * M81.16 "মাস শেষে টাকা": one provider lets one office pay on a day of the
 * next month. The provider says yes first, with a limit in taka and the day,
 * both typed; then the office. Off until both did, and only for an office
 * whose paper HisabDali has looked at. A bill keeps the day it was made with
 * (service_bills.pay_by); one that would go over the limit is paid as usual.
 * Added by hand (batch 48).
 */
final class OfficeMonthly
{
    /** Offices this business was ever asked by. @return Builder<ServiceOffice> */
    public static function officesOf(string $businessId): Builder
    {
        return ServiceOffice::query()->whereIn('service_offices.id', ServiceBooking::query()->whereNotNull('service_office_id')
            ->whereIn('id', BookingAsk::query()->where('business_id', $businessId)->select('service_booking_id'))->select('service_office_id'));
    }

    /** By the provider; other figures than those agreed on wait for the office again. @throws OfficeException */
    public static function offer(string $businessId, ServiceOffice $office, int $limitPaisa, int $payDay, User $by): OfficeTerm
    {
        return DB::transaction(function () use ($businessId, $office, $limitPaisa, $payDay, $by) {
            $row = OfficeRules::lock((string) $office->getKey());
            $row->isActive() || throw new OfficeException('not_active', field: 'limit');
            $row->isChecked() || throw new OfficeException('not_checked', field: 'limit');
            $limitPaisa > 0 || throw new OfficeException('limit', field: 'limit');
            $payDay >= 1 && $payDay <= 28 || throw new OfficeException('pay_day', field: 'pay_day');
            $term = self::of($businessId, (string) $row->getKey()) ?? (new OfficeTerm)->forceFill(['service_office_id' => $row->getKey(), 'business_id' => $businessId]);

            if ($term->exists && $term->state !== OfficeTerm::OFF && $term->limit_paisa === $limitPaisa && $term->pay_day === $payDay) {
                return $term;
            }

            $term->forceFill(['state' => OfficeTerm::OFFERED, 'limit_paisa' => $limitPaisa, 'pay_day' => $payDay, 'offered_by' => $by->getKey(), 'agreed_by' => null, 'agreed_at' => null])->save();
            self::note($term, $row, 'offered');
            OfficeNotices::people($row, 'pay', 'monthly_offered', $term->getKey().$term->updated_at?->format('YmdHisu'), fn () => ['provider' => $term->providerName(), 'limit' => Money::show($limitPaisa), 'day' => Display::number($payDay)],
                route('account.service_offices.bills', $row, absolute: false));

            return $term;
        });
    }

    /** By somebody of the office who pays or manages. @throws OfficeException */
    public static function agree(User $by, ServiceOffice $office, string $businessId, ?string $seen = null): OfficeTerm
    {
        return DB::transaction(function () use ($by, $office, $businessId, $seen) {
            $row = OfficeRules::lock((string) $office->getKey());
            OfficeRules::must($by, (string) $row->getKey(), 'pay,manage');
            $row->isActive() && $row->isChecked() || throw new OfficeException('not_checked');
            $term = self::of($businessId, (string) $row->getKey());

            if ($term?->state === OfficeTerm::ON) {
                return $term;
            }
            if ($term?->state !== OfficeTerm::OFFERED || ($seen !== null && $seen !== $term->limit_paisa.'-'.$term->pay_day)) {
                throw new OfficeException('offer_gone');
            }

            $term->forceFill(['state' => OfficeTerm::ON, 'agreed_by' => $by->getKey(), 'agreed_at' => now()])->save();
            self::note($term, $row, 'on');
            OfficeNotices::provider($businessId, $row, 'monthly_on', $term->getKey().now()->format('YmdHisu'));

            return $term;
        });
    }

    /** By either: bills made from now on are paid as usual, those made before keep their day. @param User|null $by of the office; null = the provider's people, whose right the route asks @throws OfficeException */
    public static function stop(ServiceOffice $office, string $businessId, ?User $by = null): void
    {
        DB::transaction(function () use ($office, $businessId, $by) {
            $row = OfficeRules::lock((string) $office->getKey());
            $by === null || OfficeRules::must($by, (string) $row->getKey(), 'pay,manage');
            $term = self::of($businessId, (string) $row->getKey());

            if ($term === null || $term->state === OfficeTerm::OFF) {
                return;
            }

            $term->forceFill(['state' => OfficeTerm::OFF])->save();
            self::note($term, $row, 'off');
            $once = $term->getKey().now()->format('YmdHisu');
            $by === null ? OfficeNotices::people($row, 'pay', 'monthly_off', $once, fn () => ['provider' => $term->providerName()], route('account.service_offices.bills', $row, absolute: false))
                : OfficeNotices::provider($businessId, $row, 'monthly_off_by_office', $once);
        });
    }

    /** Called by Bills when a bill is made, with its booking locked: the day it is paid on, when both had agreed and the limit holds it. */
    public static function onBill(ServiceBill $bill, ServiceBooking $booking): void
    {
        if ($booking->service_office_id === null || $bill->business_id === null || ! $bill->isOpen()) {
            return;
        }

        $term = OfficeTerm::query()->where('service_office_id', $booking->service_office_id)->where('business_id', $bill->business_id)->where('state', OfficeTerm::ON)->lockForUpdate()->first();

        if ($term === null || ! $booking->office()->firstOrFail()->isChecked() || self::open($term, (string) $bill->getKey()) + $bill->left() > $term->limit_paisa) {
            return;
        }

        $bill->forceFill(['pay_by' => CarbonImmutable::now('Asia/Dhaka')->startOfMonth()->addMonth()->day($term->pay_day)->toDateString()])->save();
    }

    /** What stands on the monthly account now. */
    public static function open(OfficeTerm $term, ?string $without = null): int
    {
        return (int) ServiceBill::query()->where('business_id', $term->business_id)->whereNotNull('pay_by')->whereIn('state', ServiceBill::OPEN)->when($without, fn ($q) => $q->whereKeyNot($without))
            ->whereHas('booking', fn ($q) => $q->where('service_office_id', $term->service_office_id))->get()->sum(fn (ServiceBill $b) => $b->left());
    }

    public static function of(string $businessId, string $officeId): ?OfficeTerm
    {
        return OfficeTerm::query()->with('business')->where('service_office_id', $officeId)->where('business_id', $businessId)->first();
    }

    /** The job, once a day: one calm line for each office and provider some days before the day, and no more. @return int offices and providers */
    public static function remind(): int
    {
        $until = now('Asia/Dhaka')->addDays((int) OfficeRules::get('remind_days'))->toDateString();
        $rows = ServiceBill::query()->with('booking.office')->whereNotNull('pay_by')->whereNull('pay_reminded_at')->where('pay_by', '<=', $until)->whereIn('state', ServiceBill::OPEN)
            ->whereHas('booking', fn ($q) => $q->whereNotNull('service_office_id'))->orderBy('pay_by')->orderBy('id')->limit(2000)->get()
            ->groupBy(fn (ServiceBill $b) => $b->booking->service_office_id.'|'.$b->business_id.'|'.$b->pay_by->toDateString());

        foreach ($rows as $key => $bills) {
            $first = $bills->first();
            $sum = (int) $bills->sum(fn (ServiceBill $b) => $b->left());
            ServiceBill::query()->whereKey($bills->modelKeys())->update(['pay_reminded_at' => now()]);
            OfficeNotices::people($first->booking->office, 'pay', 'pay_day', hash('xxh128', $key), fn () => ['provider' => $first->provider_name, 'amount' => Money::show($sum), 'count' => Display::number($bills->count()), 'date' => (string) Display::date($first->pay_by)],
                route('account.service_offices.bills', $first->booking->office, absolute: false));
        }

        return $rows->count();
    }

    private static function note(OfficeTerm $term, ServiceOffice $office, string $what): void
    {
        Audit::record('commerce.service_office.monthly_'.$what, $office, summary: __('service_offices.audit.monthly_'.$what, ['office' => $office->name], 'bn'), meta: ['limit_paisa' => $term->limit_paisa, 'pay_day' => $term->pay_day], business: (string) $term->business_id);
    }
}
