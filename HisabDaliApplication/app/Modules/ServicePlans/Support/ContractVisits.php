<?php

namespace App\Modules\ServicePlans\Support;

use App\Models\User;
use App\Modules\ServiceBookings\Models\ServiceBooking;
use App\Modules\ServiceBookings\Support\BookingException;
use App\Modules\ServiceBookings\Support\Bookings;
use App\Modules\ServiceCatalog\Models\ServiceItem;
use App\Modules\ServicePlans\Models\ContractVisit;
use App\Modules\ServicePlans\Models\ServiceContract;
use App\Support\Display;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * M81.16 The visits of a yearly contract. The buyer picks the day and the
 * slot of that provider; the visit is a usual booking without a price
 * (Bookings::place), with its codes, steps, quotes for extra work and
 * complaints. The visit here follows the booking (follow): done with it, and
 * due again when it did not happen. A month that went by makes it "missed";
 * it can be done later within the term. Added by hand (batch 48).
 */
final class ContractVisits
{
    /**
     * @param  string|null  $visitId  the visit that is due; null = a free call-out in between
     * @param  array{day: string, slot: string, words?: ?string, form_key: string}  $data
     *
     * @throws ContractException|BookingException
     */
    public static function book(User $buyer, string $number, ?string $visitId, array $data): ServiceBooking
    {
        return DB::transaction(function () use ($buyer, $number, $visitId, $data) {
            Bookings::lockPerson((string) $buyer->getKey());
            $id = Contracts::own($buyer, $number);
            $have = ServiceBooking::query()->where('form_key', $data['form_key'])->first();

            if ($have !== null) {
                return (string) $have->service_contract_id === $id ? $have : throw new ContractException('again');
            }

            $c = ServiceContract::query()->lockForUpdate()->findOrFail($id);
            $c->isActive() || throw new ContractException('state');
            $item = ServiceItem::query()->with(['category', 'options'])->find($c->service_item_id) ?? throw new ContractException('no_service');
            $provider = $c->provider ?? throw new ContractException('no_provider');

            if ($data['day'] > $c->ends_on->toDateString() || $data['day'] < $c->starts_on->toDateString()) {
                throw new ContractException('outside', ['from' => Display::date($c->starts_on), 'to' => Display::date($c->ends_on)], 'day');
            }

            $visit = $visitId === null ? self::callout($c, $data['day']) : ContractVisit::query()->where('service_contract_id', $id)->where('kind', ContractVisit::VISIT)->findOrFail($visitId);
            $visit->isOpen() || throw new ContractException('visit_state');

            if ($visit->kind === ContractVisit::VISIT && $data['day'] < $visit->due_month->toDateString()) {
                throw new ContractException('too_early', ['date' => Display::date($visit->due_month)], 'day');
            }

            $about = trim(__('service_contracts.booking.'.$visit->kind, ['number' => $c->number, 'units' => $c->units->pluck('name')->implode('; ')]).(blank($data['words'] ?? null) ? '' : "\n".$data['words']));
            $booking = Bookings::place($buyer, $item, [
                'quantity' => $c->units_count, 'district' => $c->district, 'upazila' => $c->upazila, 'address' => $c->address, 'day' => $data['day'], 'slot' => $data['slot'], 'provider' => $provider->slug,
                'problem' => mb_substr($about, 0, 500), 'name' => $c->service_office_id === null ? $c->buyer_name : (string) $buyer->name, 'mobile' => (string) $buyer->mobile, 'payment' => 'cash', 'form_key' => $data['form_key'],
            ] + ($c->service_office_id === null ? [] : ['office' => ['service_office_id' => $c->service_office_id, 'office_place_id' => $c->service_office_place_id, 'office_asked_by' => $buyer->getKey()]]), contract: $c);
            $visit->forceFill(['state' => ContractVisit::BOOKED, 'booking_id' => $booking->getKey(), 'told_at' => $visit->told_at ?? now()])->save();

            return $booking;
        });
    }

    /** Called after every step of a booking of a contract (Bookings::step), and by the job: the visits stand where their bookings are. Never throws. */
    public static function follow(string $contractId): void
    {
        try {
            $again = false;
            $c = Contracts::under($contractId, function (ServiceContract $c) use (&$again) {
                foreach ($c->visits()->where('state', ContractVisit::BOOKED)->with('booking')->get() as $visit) {
                    $booking = $visit->booking;

                    if ($booking?->state === ServiceBooking::DONE) {
                        $visit->forceFill(['state' => ContractVisit::DONE, 'done_at' => $booking->done_at ?? now()])->save();
                    } elseif ($booking === null || in_array($booking->state, [ServiceBooking::CANCELLED, ServiceBooking::LAPSED], true)) {
                        // The provider's side fell through, so the buyer hears that another day is needed; who cancelled it themselves knows.
                        $again = $again || $booking?->closed_by !== 'buyer';
                        $visit->kind === ContractVisit::CALLOUT ? $visit->delete() : $visit->forceFill(['state' => self::monthIsOver($visit) ? ContractVisit::MISSED : ContractVisit::DUE, 'booking_id' => null])->save();
                    }
                }
            });
            $again && $c->isActive() && ContractNotices::buyer($c, 'visit_again', '.'.now()->timestamp);
            ContractBooks::follow($contractId);
        } catch (Throwable $e) {
            Log::warning('service_contracts.follow failed', ['contract' => $contractId, 'error' => $e->getMessage()]);
        }
    }

    /** Visits something has to be done about: their month has come and nobody was told, their month is over, or their booking ended without a word here. */
    public static function toLookAt(): Builder
    {
        $month = CarbonImmutable::now('Asia/Dhaka')->startOfMonth()->toDateString();

        return ContractVisit::query()->whereHas('contract', fn (Builder $q) => $q->where('state', ServiceContract::ACTIVE))->where(fn (Builder $q) => $q
            ->where(fn (Builder $w) => $w->where('state', ContractVisit::DUE)->where('due_month', '<=', $month)->whereNull('told_at'))
            ->orWhere(fn (Builder $w) => $w->where('state', ContractVisit::DUE)->where('due_month', '<', $month))
            ->orWhere(fn (Builder $w) => $w->where('state', ContractVisit::BOOKED)->where(fn (Builder $b) => $b->whereNull('booking_id')->orWhereHas('booking', fn (Builder $s) => $s->whereIn('state', [ServiceBooking::DONE, ServiceBooking::CANCELLED, ServiceBooking::LAPSED])))))->orderBy('due_month');
    }

    /** The job, for one contract. */
    public static function look(string $contractId): bool
    {
        self::follow($contractId);
        $told = [];
        $c = Contracts::under($contractId, function (ServiceContract $c) use (&$told) {
            $month = CarbonImmutable::now('Asia/Dhaka')->startOfMonth()->toDateString();

            foreach ($c->isActive() ? $c->visits()->where('state', ContractVisit::DUE)->where('due_month', '<=', $month)->get() : [] as $visit) {
                $over = self::monthIsOver($visit);
                ($over || $visit->told_at === null) && $told[] = [$over ? 'missed' : 'due', $visit];
                $visit->forceFill(['state' => $over ? ContractVisit::MISSED : ContractVisit::DUE, 'told_at' => $visit->told_at ?? now()])->save();
            }
        });

        foreach ($told as [$key, $visit]) {
            $more = ['no' => fn () => Display::number($visit->no), 'month' => fn () => self::month($visit->due_month)];
            ContractNotices::buyer($c, 'visit_'.$key, '.'.$visit->no, $more);
            ContractNotices::provider($c, 'visit_'.$key, '.'.$visit->no, $more);
        }

        return true;
    }

    /** "জানুয়ারি ২০২৭" */
    public static function month(\DateTimeInterface $day): string
    {
        return Display::digits(CarbonImmutable::instance($day)->locale(app()->getLocale())->isoFormat('MMMM YYYY'));
    }

    /** A free call-out that is not used up yet; it is a row only when it is booked. */
    private static function callout(ServiceContract $c, string $day): ContractVisit
    {
        $c->calloutsLeft() > 0 || throw new ContractException('no_callouts');

        return (new ContractVisit)->forceFill(['service_contract_id' => $c->getKey(), 'kind' => ContractVisit::CALLOUT, 'no' => (int) $c->visits()->where('kind', ContractVisit::CALLOUT)->max('no') + 1, 'due_month' => CarbonImmutable::parse($day)->startOfMonth()->toDateString()]);
    }

    private static function monthIsOver(ContractVisit $visit): bool
    {
        return $visit->due_month->toDateString() < CarbonImmutable::now('Asia/Dhaka')->startOfMonth()->toDateString();
    }
}
