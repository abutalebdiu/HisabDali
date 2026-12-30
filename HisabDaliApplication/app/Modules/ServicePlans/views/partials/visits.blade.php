{{-- M81.16 The visits of a contract with their booking. Needs $c; $panel = the provider looks, $plain = no links at all (admin). Added by hand (batch 48). --}}
@php
    use App\Modules\ServiceBookings\Support\BookingWords as W; use App\Modules\ServicePlans\Support\ContractVisits; use App\Support\Display;
    $panel = $panel ?? false; $plain = $plain ?? false; $s = fn (string $key, array $fill = []) => __('service_contracts.show.'.$key, $fill);
@endphp
<ul class="divide-y divide-gray-100 text-sm">
    @foreach ($c->visits as $visit)
        <li class="flex flex-wrap items-center justify-between gap-2 py-2.5">
            <span class="min-w-0"><span class="block font-medium text-gray-900">{{ $s($visit->kind === 'callout' ? 'callout_no' : 'visit_no', ['n' => Display::number($visit->no)]) }} · {{ ContractVisits::month($visit->due_month) }}</span>
                <span @class(['block', 'text-emerald-700' => $visit->state === 'done', 'text-amber-800' => $visit->state === 'missed', 'text-gray-600' => ! in_array($visit->state, ['done', 'missed'], true)])>{{ __('service_contracts.visit_states.'.$visit->state) }}@if ($visit->done_at): {{ W::time($visit->done_at) }}@elseif ($visit->booking): {{ W::when($visit->booking->day, $visit->booking->slot) }}@endif</span></span>
            @if ($visit->booking && ! $plain)
                <a href="{{ route($panel ? 'panel.service_bookings.show' : 'services.booking', $visit->booking->number) }}" class="font-medium text-emerald-700 hover:underline">{{ Display::digits($visit->booking->number) }}</a>
            @elseif (! $panel && ! $plain && $c->isActive() && $visit->isOpen())
                @if ($visit->due_month->toDateString() <= App\Modules\ServiceProviders\Support\Availability::lastDay())<a href="{{ route('account.service_contracts.visit', [$c->number, 'visit' => $visit->getKey()]) }}" class="inline-flex h-10 items-center rounded-xl bg-teal-600 px-4 font-semibold text-white hover:bg-teal-700">{{ $s('pick') }}</a>
                @else<span class="text-xs text-gray-500">{{ $s('month_from', ['month' => ContractVisits::month($visit->due_month)]) }}</span>@endif
            @endif
        </li>
    @endforeach
</ul>
