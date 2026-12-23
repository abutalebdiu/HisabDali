{{-- M44.03 On the page of a customer: bookings that stand and money paid ahead, which is not in the balance above. Needs $party. Added by hand (batch 27). --}}
@php use App\Modules\Ledger\Support\Money; use App\Modules\Reports\Support\ModuleSwitch; use App\Modules\TravelBookings\Models\TravelBooking; use App\Modules\TravelBookings\Support\Payments; use App\Support\Access\Access; use App\Support\Access\CurrentBusiness; use App\Support\Display; @endphp
@if (Access::allows('service.travel.booking.view') && ModuleSwitch::on(CurrentBusiness::get(), 'service.travel'))
    @php
        $trips = TravelBooking::query()->where('party_id', $party->getKey())->with(['operation', 'group', 'dues'])->orderByDesc('created_at')->limit(20)->get();
        $tripMoney = Payments::ofMany($trips);
        $trips = $trips->filter(fn ($b) => $b->isOpen() || $tripMoney[(string) $b->getKey()]['held'] > 0 || $tripMoney[(string) $b->getKey()]['left'] > 0);
    @endphp
    @if ($trips->isNotEmpty())
        <section class="card" aria-labelledby="trips-title">
            <h2 id="trips-title" class="font-semibold">{{ __('travel_bookings.title') }}</h2>
            <ul class="divide-y divide-gray-100 text-sm">
                @foreach ($trips as $trip)
                    @php $sum = $tripMoney[(string) $trip->getKey()]; @endphp
                    <li class="flex items-start justify-between gap-3 py-2"><span class="min-w-0"><a href="{{ route('panel.travel_bookings.show', $trip) }}" class="hover:underline">{{ $trip->group?->label() }}</a><span class="block text-xs text-gray-600">{{ Display::digits($trip->number()) }} · {{ $trip->stateLabel() }}</span></span>
                        <span class="shrink-0 text-right">@if ($sum['held'] > 0)<span class="block">{{ __('travel_bookings.columns.held') }}: {{ Money::show($sum['held']) }}</span>@endif @if ($sum['left'] > 0)<span class="block text-xs text-gray-600">{{ __('travel_bookings.part_left', ['amount' => Money::show($sum['left'])]) }}</span>@endif</span></li>
                @endforeach
            </ul>
            <p class="help">{{ __('travel_bookings.help.party') }}</p>
        </section>
    @endif
@endif
