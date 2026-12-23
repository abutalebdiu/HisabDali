{{-- M39.01 Which vehicle is free when (/panel/rentals/calendar): seven days in small boxes, or one day with its hours. Needs $view, $from, $days, $vehicles, $taken (VehicleDays::between), $step, $today. Added by hand (batch 24). --}}
@php
    use App\Modules\Rentals\Models\Rental; use App\Modules\Rentals\Support\RentalWords; use App\Modules\Rentals\Support\VehicleDays; use App\Modules\Vehicles\Support\Vehicles; use App\Support\Access\Access; use App\Support\Display;
    $may = Access::allows('transport.rental.booking.manage');
    $link = fn (array $q) => route('panel.rentals.calendar', $q + ['view' => $view, 'from' => $from->toDateString()]);
@endphp
<x-layouts.panel :title="__('rentals.calendar.title')">
    <h1 class="text-xl font-semibold sm:text-2xl">{{ __('rentals.calendar.title') }}</h1>
    <p class="mb-3 mt-1 text-sm text-gray-600">{{ __('rentals.calendar.intro') }}</p>
    @include('rentals::partials.nav', ['at' => 'calendar'])
    <div class="mb-4 flex flex-wrap items-center gap-2 text-sm">
        <a href="{{ $link(['from' => $from->subDays($step)->toDateString()]) }}" class="btn-secondary" aria-label="{{ __('rentals.calendar.before') }}">‹</a>
        <span class="font-medium">{{ Display::date($from) }}@if ($step > 1) – {{ Display::date($days->last()) }}@endif</span>
        <a href="{{ $link(['from' => $from->addDays($step)->toDateString()]) }}" class="btn-secondary" aria-label="{{ __('rentals.calendar.after') }}">›</a>
        <a href="{{ $link(['from' => $today]) }}" class="btn-secondary">{{ __('rentals.calendar.today') }}</a>
        <a href="{{ $link(['view' => $view === 'day' ? 'week' : 'day']) }}" class="btn-secondary">{{ __('rentals.calendar.'.($view === 'day' ? 'week' : 'day')) }}</a>
    </div>
    @if ($vehicles->isEmpty())
        <p class="card text-gray-600">{{ __('rentals.no_vehicles') }}</p>
    @else
        <ul class="space-y-3">
            @foreach ($vehicles as $vehicle)
                @php $id = (string) $vehicle->getKey(); $rows = collect($taken[$id] ?? []); @endphp
                <li class="card !p-3">
                    <p class="mb-2 font-medium">{{ Vehicles::label($vehicle) }}</p>
                    @if ($view === 'week')
                        <div class="grid grid-cols-7 gap-1 text-center text-xs">
                            @foreach ($days as $day)
                                @php $of = $rows->filter(fn (Rental $r) => $r->from_at->lessThan($day->addDay()) && VehicleDays::until($r)->greaterThan($day)); $one = $of->first(); @endphp
                                <div>
                                    <span @class(['block text-gray-500', 'font-semibold text-emerald-700' => $day->toDateString() === $today])>{{ __('rentals.calendar.week_days.'.$day->dayOfWeek) }}<br>{{ Display::digits($day->format('j')) }}</span>
                                    @if ($of->isEmpty())
                                        @if ($may && $day->toDateString() >= $today)<a href="{{ route('panel.rentals.create', ['asset' => $id, 'from_at' => $day->format('Y-m-d').'T08:00', 'to_at' => $day->format('Y-m-d').'T20:00']) }}" class="mt-1 block rounded-md border border-dashed border-emerald-400 bg-emerald-50 py-2 text-emerald-800">{{ __('rentals.calendar.free') }}</a>@else<span class="mt-1 block rounded-md border border-gray-200 py-2 text-gray-500">{{ __('rentals.calendar.free') }}</span>@endif
                                    @else
                                        <a href="{{ $of->count() === 1 ? route('panel.rentals.show', $one) : $link(['view' => 'day', 'from' => $day->toDateString()]) }}" @class(['mt-1 block rounded-md py-2 font-medium', 'bg-rose-600 text-white' => $of->contains(fn (Rental $r) => $r->isLate()), 'bg-sky-600 text-white' => ! $of->contains(fn (Rental $r) => $r->isLate())])>{{ $of->count() === 1 ? __('rentals.calendar.taken') : __('rentals.calendar.taken_times', ['count' => Display::number($of->count())]) }}</a>
                                    @endif
                                </div>
                            @endforeach
                        </div>
                    @else
                        <ul class="space-y-1 text-sm">
                            @forelse ($rows as $rental)
                                <li class="flex flex-wrap items-center justify-between gap-2"><a href="{{ route('panel.rentals.show', $rental) }}" class="hover:underline">{{ RentalWords::span($rental->out_at ?? $rental->from_at, VehicleDays::until($rental)) }} · {{ $rental->party?->name }}</a>@include('rentals::partials.state', ['rental' => $rental])</li>
                            @empty
                                <li class="text-gray-600">{{ __('rentals.calendar.whole_day_free') }}</li>
                            @endforelse
                        </ul>
                        @if ($may && $from->toDateString() >= $today)<a href="{{ route('panel.rentals.create', ['asset' => $rows->isEmpty() ? $id : null, 'from_at' => $from->format('Y-m-d').'T08:00', 'to_at' => $from->format('Y-m-d').'T20:00']) }}" class="btn-link mt-1 inline-block !px-0">{{ __('rentals.new') }}</a>@endif
                    @endif
                </li>
            @endforeach
        </ul>
        <div class="mt-4">{{ $vehicles->links() }}</div>
    @endif
</x-layouts.panel>
