{{-- M68.06 One event: what it brought, what it cost, what was left; before the bill only the two sums side by side. Needs what EventProfitController::show gives. Added by hand (batch 41). --}}
@php
    use App\Modules\EventCosts\Support\Costs; use App\Modules\EventProfit\Support\ProfitBook; use App\Modules\Ledger\Support\Money; use App\Support\Display;
    $line = 'flex justify-between gap-3 py-1.5'; $percent = ProfitBook::percent($of['left'], $of['income']);
@endphp
<x-layouts.panel :title="$booking->title.' · '.__('event_profits.title')">
    <p class="mb-2 text-sm print:hidden"><a href="{{ route('panel.event_profits.index') }}" class="btn-link !px-0">← {{ __('event_profits.title') }}</a></p>
    <h1 class="text-xl font-semibold sm:text-2xl">{{ $booking->title }}</h1>
    <p class="mb-3 text-sm text-gray-600">{{ $booking->code() }} · {{ Display::date($booking->event_on) }} · {{ $booking->whereLabel() }} · {{ __('event_profits.guests', ['n' => Display::number($booking->guests)]) }} · {{ $booking->stateLabel() }}</p>
    <div class="max-w-2xl space-y-4">
        @if ($open)
            <section class="card border border-amber-200 bg-amber-50"><h2 class="font-semibold">{{ __('event_profits.open.title') }}</h2><p class="mt-1 text-sm text-gray-700">{{ __('event_profits.open.help') }}</p>
                <dl class="mt-2 divide-y divide-amber-100"><div class="{{ $line }}"><dt>{{ __('event_profits.open.agreed') }}</dt><dd class="font-semibold tabular-nums">{{ Money::show($agreed) }}</dd></div><div class="{{ $line }}"><dt>{{ __('event_profits.open.cost') }}</dt><dd class="font-semibold tabular-nums">{{ Money::signed($of['cost']) }}</dd></div></dl></section>
        @else
            @if ($off)<p class="card text-sm">{{ __('event_profits.off') }}</p>@endif
            <section @class(['card border', 'border-emerald-200 bg-emerald-50' => $of['left'] >= 0, 'border-rose-200 bg-rose-50' => $of['left'] < 0])><p class="text-gray-700">{{ __('event_profits.'.($of['left'] < 0 ? 'loss' : 'left')) }}</p><p class="text-3xl font-semibold tabular-nums">{{ Money::show(abs($of['left'])) }}</p>
                <p class="mt-1 text-sm text-gray-700">{{ implode(' · ', array_filter([$percent === null ? null : __('event_profits.percent', ['n' => Display::number($percent)]), ! $off && $booking->guests > 0 ? __('event_profits.each').' '.Money::signed(intdiv($of['left'], $booking->guests)) : null])) }}</p></section>
        @endif
        <section class="card"><h2 class="{{ $line }} font-semibold"><span>{{ __('event_profits.in') }}</span><span class="tabular-nums">{{ Money::signed($of['income']) }}</span></h2>
            @if ($headings === [])<p class="text-sm text-gray-600">{{ __('event_profits.nothing_in') }}</p>@endif
            <ul class="divide-y divide-gray-100 text-sm">@foreach ($headings as $h)<li class="{{ $line }}"><span>{{ $h['name'] }}</span><span class="tabular-nums">{{ Money::signed($h['paisa']) }}</span></li>@endforeach</ul></section>
        <section class="card"><h2 class="{{ $line }} font-semibold"><span>{{ __('event_profits.out') }}</span><span class="tabular-nums">{{ Money::signed($of['cost']) }}</span></h2>
            @if ($of['cost'] === 0)<p class="text-sm text-gray-600">{{ __('event_profits.nothing_out') }}</p>@endif
            <ul class="divide-y divide-gray-100 text-sm">@foreach (array_keys(Costs::KINDS) as $k)@continue($costs[$k] === 0)<li class="{{ $line }}"><span>{{ __('event_costs.kinds.'.$k) }}</span><span class="tabular-nums">{{ Money::signed($costs[$k]) }}</span></li>@endforeach</ul>
            @if ($teams > 0)<p class="{{ $line }} mt-2 border-t border-gray-100 text-sm text-amber-900"><span>{{ __('event_profits.teams') }}</span><span class="shrink-0 font-semibold tabular-nums">{{ Money::show($teams) }}</span></p>@endif</section>
        <p class="text-sm text-gray-600">{{ __('event_profits.not_in') }}</p>
        <p class="flex flex-wrap gap-2 print:hidden">@if ($mayCosts)<a href="{{ route('panel.event_costs.event', $booking) }}" class="btn-secondary">{{ __('event_profits.see_costs') }}</a>@endif @if ($mayBooking)<a href="{{ route('panel.event_bookings.show', $booking) }}" class="btn-secondary">{{ __('event_profits.see_booking') }}</a>@endif</p>
    </div>
</x-layouts.panel>
