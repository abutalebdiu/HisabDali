{{-- M43.04 One day (/panel/laundry_trips?day=), by who goes. Needs what LaundryTripController::index gives. Added by hand (batch 27). --}}
@php use App\Modules\LaundryPrices\Support\LaundryWords; use App\Modules\LaundryTrips\Controllers\LaundryTripController; use App\Support\Display; use Carbon\CarbonImmutable; $at = CarbonImmutable::parse($day); $sees = LaundryTripController::sees($day); @endphp
<x-layouts.panel :title="__('laundry_trips.title')">
    <div class="mb-3 flex flex-wrap items-start justify-between gap-3">
        <div><h1 class="text-xl font-semibold sm:text-2xl">{{ __('laundry_trips.title') }}</h1><p class="mt-1 max-w-3xl text-sm text-gray-600">{{ __('laundry_trips.intro') }}</p></div>
        @if ($may)<div class="flex flex-wrap gap-2"><a href="{{ route('panel.laundry_trips.create', ['kind' => 'fetch']) }}" class="btn-primary">+ {{ __('laundry_trips.new.fetch') }}</a><a href="{{ route('panel.laundry_trips.create', ['kind' => 'bring']) }}" class="btn-primary">+ {{ __('laundry_trips.new.bring') }}</a></div>@endif
    </div>
    @include('laundry_trips::partials.nav', ['at' => 'day'])
    @foreach (['trip', 'day', 'work', 'pieces'] as $field)@error($field)<div class="alert-error mb-4" role="alert">{{ $message }}</div>@enderror @endforeach
    <form method="GET" action="{{ route('panel.laundry_trips.index') }}" class="mb-4 flex flex-wrap items-center gap-2 text-sm">
        <a href="{{ route('panel.laundry_trips.index', ['day' => $at->subDay()->toDateString()]) }}" class="btn-secondary" aria-label="{{ __('laundry_trips.day.before') }}">‹</a>
        <span class="font-medium">{{ LaundryWords::day($day) }}</span>
        <a href="{{ route('panel.laundry_trips.index', ['day' => $at->addDay()->toDateString()]) }}" class="btn-secondary" aria-label="{{ __('laundry_trips.day.after') }}">›</a>
        @if ($day !== $today)<a href="{{ route('panel.laundry_trips.index') }}" class="btn-secondary">{{ __('laundry_trips.day.today') }}</a>@endif
        <input type="date" name="day" value="{{ $day }}" class="input !w-auto" aria-label="{{ __('laundry_trips.fields.day') }}"><button type="submit" class="btn-secondary">{{ __('laundry_trips.day.go') }}</button>
    </form>
    @if ($money > 0)<p class="mb-4 rounded-lg border border-amber-300 bg-amber-50 px-4 py-3 text-sm text-amber-900" role="note">{{ __('laundry_trips.money.short', ['count' => Display::number($money)]) }} <a href="{{ route('panel.laundry_trips.money') }}" class="btn-link">{{ __('laundry_work.look') }}</a></p>@endif

    @if ($earlier->isNotEmpty())
        <section class="mb-4"><h2 class="mb-1 font-semibold text-rose-700">{{ __('laundry_trips.earlier') }} ({{ Display::number($earlier->count()) }})</h2>
            <ul class="card divide-y divide-gray-100 !p-0">@foreach ($earlier as $trip)<li class="flex flex-wrap items-center justify-between gap-2 px-3 py-2 sm:px-4"><a href="{{ route('panel.laundry_trips.show', $trip) }}" class="hover:underline"><span class="font-medium">{{ __('laundry_trips.kinds.'.$trip->kind) }}: {{ $trip->name() }}</span> <span class="text-sm text-gray-600">{{ Display::date($trip->day) }}@if ($trip->worker_name) · {{ $trip->worker_name }}@endif</span></a>@include('laundry_trips::partials.state')</li>@endforeach</ul>
        </section>
    @endif

    @if ($people === [])<p class="card text-gray-600">{{ __('laundry_trips.empty') }}</p>@endif
    @foreach ($people as $who => $trips)
        <section class="mb-4">
            <div class="mb-1 flex flex-wrap items-baseline justify-between gap-2"><h2 class="font-semibold">{{ $trips->last()->worker_name ?? __('laundry_trips.nobody') }} ({{ Display::number($trips->count()) }})</h2><a href="{{ route('panel.laundry_trips.sheet', ['day' => $day, 'who' => $who]) }}" class="btn-link !px-0 text-sm">{{ __('laundry_trips.sheet.open') }}</a></div>
            <ul class="card divide-y divide-gray-100 !p-0">
                @foreach ($trips as $trip)
                    <li id="t-{{ $trip->getKey() }}" class="px-3 py-3 sm:px-4"><div class="flex items-start justify-between gap-3"><a href="{{ route('panel.laundry_trips.show', $trip) }}" class="min-w-0 hover:underline">@include('laundry_trips::partials.head')</a>@include('laundry_trips::partials.state')</div>@include('laundry_trips::partials.presses', ['to' => 'day'])</li>
                @endforeach
            </ul>
        </section>
    @endforeach
    <p class="text-sm text-gray-600">{{ __('laundry_trips.no_online') }}</p>
</x-layouts.panel>
