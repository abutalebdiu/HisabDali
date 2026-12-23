{{-- M43.04 The stops of one person on one day, for the phone (/panel/laundry_trips/sheet?day=&who=). Needs what LaundryTripController::sheet gives. Added by hand (batch 27). --}}
@php use App\Modules\LaundryPrices\Support\LaundryWords; use App\Modules\Ledger\Support\Money; use App\Support\Display; @endphp
<x-layouts.panel :title="__('laundry_trips.nav.sheet')">
    <h1 class="text-xl font-semibold sm:text-2xl">{{ $name ?? __('laundry_trips.nav.sheet') }}</h1>
    <p class="mb-3 text-gray-700">{{ LaundryWords::day($day) }}</p>
    @include('laundry_trips::partials.nav', ['at' => 'sheet'])
    @foreach (['trip', 'day', 'work', 'pieces'] as $field)@error($field)<div class="alert-error mb-4" role="alert">{{ $message }}</div>@enderror @endforeach
    <p class="mb-4 flex flex-wrap gap-2">@foreach ($people as $key => $of)<a href="{{ route('panel.laundry_trips.sheet', ['day' => $day, 'who' => $key]) }}" @if ($key === $who) aria-current="true" @endif class="{{ $key === $who ? 'btn-primary' : 'btn-secondary' }}">{{ $of->last()->worker_name ?? __('laundry_trips.nobody') }} ({{ Display::number($of->count()) }})</a>@endforeach</p>
    @if ($hand > 0)<p class="mb-4 rounded-lg border border-amber-300 bg-amber-50 px-4 py-3 text-sm text-amber-900" role="note">{{ __('laundry_trips.money.hand', ['sum' => Money::show($hand)]) }}</p>@endif
    @if ($trips->isEmpty())
        <p class="card text-gray-600">{{ __('laundry_trips.sheet.empty') }}</p>
    @else
        <ol class="card mb-4 divide-y divide-gray-100 !p-0">
            @foreach ($trips as $i => $trip)
                <li id="t-{{ $trip->getKey() }}" class="px-3 py-3 sm:px-4"><div class="flex items-start gap-3"><span class="w-6 shrink-0 text-lg font-semibold">{{ Display::number($i + 1) }}</span><a href="{{ route('panel.laundry_trips.show', $trip) }}" class="min-w-0 grow hover:underline">@include('laundry_trips::partials.head')</a>@include('laundry_trips::partials.state')</div>@include('laundry_trips::partials.presses', ['to' => 'sheet'])</li>
            @endforeach
        </ol>
        <p class="mb-4 text-sm"><a href="{{ route('panel.laundry_trips.sheet', ['day' => $day, 'who' => $who, 'print' => 1]) }}" class="btn-secondary">{{ __('laundry_work.print.button') }}</a></p>
        @if ($may && $trips->count() > 1)
            <details class="card"><summary class="cursor-pointer font-semibold">{{ __('laundry_trips.sheet.order') }}</summary>
                <p class="mt-1 text-sm text-gray-600">{{ __('laundry_trips.sheet.order_help') }}</p>
                <form method="POST" action="{{ route('panel.laundry_trips.sort') }}" class="mt-2 space-y-2">@csrf<input type="hidden" name="day" value="{{ $day }}"><input type="hidden" name="who" value="{{ $who }}">
                    @foreach ($trips as $i => $trip)<div class="flex items-center gap-3"><input type="text" inputmode="numeric" maxlength="3" id="s_{{ $trip->no }}" name="place[{{ $trip->getKey() }}]" value="{{ Display::number($i + 1) }}" class="input !w-16"><label for="s_{{ $trip->no }}">{{ $trip->name() }}@if ($trip->area) · {{ $trip->area->name }}@endif</label></div>@endforeach
                    <button type="submit" class="btn-secondary">{{ __('ui.save') }}</button>
                </form>
            </details>
        @endif
    @endif
</x-layouts.panel>
