{{-- M58.05 One customer on the list. Needs $c, $prices, $due, $today, $l. Added by hand (batch 36). --}}
@php use App\Modules\Ledger\Support\Money; use App\Support\Display; $price = $prices[(string) $c->getKey()]; $owes = $due[(string) $c->party_id] ?? 0; @endphp
<li class="card !p-0"><a href="{{ route('panel.milk_customers.show', $c) }}" class="flex items-center gap-3 p-4">
    <span class="w-7 shrink-0 text-center text-gray-500">{{ Display::number($c->round_no) }}</span>
    <span class="min-w-0 flex-1"><span class="block font-semibold">{{ $c->party->name }}</span><span class="block text-sm text-gray-600">{{ implode(' · ', array_filter([__('milk_customers.options.kind.'.$c->kind), $c->usual('morning') > 0 ? __('dairy_milk.times.morning').' '.$l($c->usual('morning')) : null, $c->usual('evening') > 0 ? __('dairy_milk.times.evening').' '.$l($c->usual('evening')) : null])) }}</span>
        <span class="block text-sm text-gray-600">{{ $price['paisa'] === null ? __('milk_customers.prices.none') : __('milk_rounds.per_litre', ['sum' => Money::show($price['paisa'])]) }}@if ($price['own']) ({{ __('milk_customers.prices.own') }})@endif</span>
        @if ($c->stopped_on)<span class="block text-sm text-amber-800">{{ __('milk_customers.stopped', ['day' => Display::date($c->stopped_on)]) }}</span>@elseif ($c->starts_on->toDateString() > $today)<span class="block text-sm text-amber-800">{{ __('milk_customers.starts', ['day' => Display::date($c->starts_on)]) }}</span>@elseif ($c->pausedOn($today))<span class="block text-sm text-amber-800">{{ __('milk_rounds.paused') }}</span>@endif
    </span>
    @if ($owes !== 0)<span class="text-right text-sm"><span class="block text-gray-600">{{ __($owes > 0 ? 'milk_customers.owes' : 'milk_customers.ahead') }}</span><strong @class(['text-amber-800' => $owes > 0])>{{ Money::show(abs($owes)) }}</strong></span>@endif
</a></li>
