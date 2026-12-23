{{--
    M39.02 The handover on the page of a rental (rentals::rentals.show):

        @includeIf('rental_handovers::partials.panel', ['rental' => $rental])

    The next step as one big button, how the vehicle was, and what still has
    to be looked at before the bill. Shows nothing to somebody who may not
    see rentals. Added by hand (batch 24).
--}}
@php
    use App\Modules\RentalHandovers\Support\Extras; use App\Modules\RentalHandovers\Support\Handovers; use App\Modules\RentalHandovers\Support\HandoverWords; use App\Modules\Rentals\Models\Rental; use App\Modules\Rentals\Support\RentalWords;
    use App\Support\Access\Access; use App\Support\Access\CurrentBusiness; use App\Support\Display;
    $handoverSees = Access::allows('transport.rental.booking.view');
    $handoverMay = $handoverSees && Access::allows('transport.rental.handover.manage');
    $handoverSides = $handoverSees ? Handovers::of($rental) : ['out' => null, 'back' => null];
    $handoverAsk = $handoverMay && $rental->state === Rental::RETURNED && $rental->invoice_voucher_id === null && $handoverSides['out'] && $handoverSides['back'];
    $handoverLines = $handoverAsk && $handoverSides['back']->extras_at === null ? Extras::lines($rental, $handoverSides['out'], $handoverSides['back'], CurrentBusiness::get()) : [];
@endphp
@if ($handoverSees && ($rental->state !== Rental::CANCELLED || $handoverSides['out']))
    <section class="card" id="handover" aria-labelledby="handover-title">
        <h2 id="handover-title" class="font-semibold">{{ __('rental_handovers.title') }}</h2>
        @include('rental_handovers::partials.problems')
        @if ($handoverSides['out'])
            <dl class="mt-2 grid gap-2 text-sm sm:grid-cols-2">
                @foreach ($handoverSides as $name => $side)
                    @if ($side)<div class="rounded-lg bg-gray-50 p-3"><dt class="font-medium">{{ __('rental_handovers.'.$name.'.column') }}: {{ RentalWords::time($side->at) }}</dt>
                        <dd class="text-gray-600">{{ $side->km === null ? __('rental_handovers.no_meter') : Display::quantity($side->km).' '.__('rental_handovers.km') }}@if ($side->fuel !== null) · {{ __('rental_handovers.tank_short') }}: {{ HandoverWords::level($side->fuel) }}@endif · {{ trans_choice('rental_handovers.photo.count', $side->photos->count(), ['count' => Display::number($side->photos->count())]) }}
                            @php $handoverBad = collect((array) $side->things)->filter(fn ($t) => $t['state'] !== 'ok'); @endphp
                            @if ($handoverBad->isNotEmpty())<span class="block">{{ $handoverBad->map(fn ($t) => HandoverWords::thing($t).': '.__('rental_handovers.states.'.$t['state']))->implode(', ') }}</span>@endif</dd></div>@endif
                @endforeach
            </dl>
        @elseif ($rental->state === Rental::PLANNED)<p class="mt-1 text-sm text-gray-600">{{ __('rental_handovers.out.next') }}</p>
        @endif
        @if ($handoverLines !== [])<p class="mt-3 rounded-lg bg-amber-50 px-3 py-2 text-sm text-amber-900">{{ __('rental_handovers.extras.waiting') }}</p>@endif
        <div class="mt-3 flex flex-wrap items-center gap-2">
            @if ($handoverMay && $rental->state === Rental::PLANNED)<a href="{{ route('panel.rental_handovers.out', $rental) }}" class="btn-primary w-full justify-center !py-3 !text-base sm:w-auto">{{ __('rental_handovers.out.do') }}</a>
            @elseif ($handoverMay && $rental->state === Rental::ACTIVE)<a href="{{ route('panel.rental_handovers.back', $rental) }}" class="btn-primary w-full justify-center !py-3 !text-base sm:w-auto">{{ __('rental_handovers.back.do') }}</a>
            @elseif ($handoverAsk)<a href="{{ route('panel.rental_handovers.extras', $rental) }}" class="{{ $handoverLines !== [] ? 'btn-primary w-full justify-center !py-3 !text-base sm:w-auto' : 'btn-secondary' }}">{{ __('rental_handovers.extras.open') }}</a>@endif
            @if ($handoverSides['out'])<a href="{{ route('panel.rental_handovers.show', $rental) }}" class="btn-secondary">{{ __('rental_handovers.look') }}</a>@endif
            <a href="{{ route('panel.rental_handovers.paper', $rental) }}" target="_blank" rel="noopener" class="btn-link">{{ __('rental_handovers.paper.print') }}</a>
            @if (Access::allows('transport.rental.settings.manage'))<a href="{{ route('panel.rental_handovers.settings') }}" class="btn-link">{{ __('rental_handovers.settings.link') }}</a>@endif
        </div>
    </section>
@endif
