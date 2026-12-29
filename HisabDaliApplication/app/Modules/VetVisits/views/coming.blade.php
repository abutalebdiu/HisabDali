{{-- M78.02 Bookings ahead, by day, and who was asked to come again. Needs $visits, $again. Added by hand (batch 45). --}}
@php use App\Support\Display; @endphp
<x-layouts.panel :title="__('vet_visits.coming.title')">
    @include('vet_visits::partials.nav', ['at' => 'coming'])
    <h1 class="mb-4 text-xl font-semibold sm:text-2xl">{{ __('vet_visits.coming.title') }}</h1>
    @if ($visits->isEmpty())<p class="card max-w-3xl text-gray-600">{{ __('vet_visits.coming.none') }}</p>@endif
    @foreach ($visits->groupBy(fn ($v) => $v->day->toDateString()) as $rows)<h2 class="mb-1 mt-4 font-semibold">{{ Display::date($rows->first()->day) }}</h2><ul class="card max-w-3xl divide-y divide-gray-100 !p-0">@foreach ($rows as $visit)@include('vet_visits::partials.row')@endforeach</ul>@endforeach
    <div class="mt-4">{{ $visits->links() }}</div>
    @if ($again->isNotEmpty())<h2 class="mb-1 mt-6 font-semibold">{{ __('vet_visits.coming.again') }}</h2>@include('vet_visits::partials.again')@endif
</x-layouts.panel>
