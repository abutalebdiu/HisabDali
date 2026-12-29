{{-- M78.02 The visits of a day: who is here in the order of coming, who is booked, the rest. Needs what VetVisitController::index gives. Added by hand (batch 45). --}}
@php use App\Support\Display; use Illuminate\Support\Carbon; @endphp
<x-layouts.panel :title="__('vet_visits.title')">
    @include('vet_visits::partials.nav', ['at' => 'day'])
    <div class="mb-4 flex flex-wrap items-center justify-between gap-3">
        <h1 class="text-xl font-semibold sm:text-2xl">{{ $day === $today ? __('vet_visits.nav.day') : __('vet_visits.title').', '.Display::date(Carbon::parse($day)) }}</h1>
        @allowed('health.vet.visit.record')<a href="{{ route('panel.vet_visits.create', $day > $today ? ['day' => $day] : []) }}" class="btn-primary">+ {{ __('vet_visits.new') }}</a>@endallowed
    </div>
    <form method="GET" action="{{ route('panel.vet_visits.index') }}" class="mb-4 flex flex-wrap items-center gap-2"><a href="{{ route('panel.vet_visits.index', ['day' => $before]) }}" class="btn-secondary">← {{ __('vet_visits.day.before') }}</a><input type="date" name="day" value="{{ $day }}" class="input !w-auto" aria-label="{{ __('vet_visits.fields.day') }}"><button type="submit" class="btn-secondary">{{ __('vet_visits.day.go') }}</button><a href="{{ route('panel.vet_visits.index', ['day' => $after]) }}" class="btn-secondary">{{ __('vet_visits.day.after') }} →</a>@if ($day !== $today)<a href="{{ route('panel.vet_visits.index') }}" class="btn-link">{{ __('vet_visits.day.today') }}</a>@endif</form>
    @if ($visits->isEmpty())<p class="card max-w-3xl text-gray-600">{{ __('vet_visits.day.none') }}</p>@endif
    @foreach ($visits->groupBy('state') as $state => $rows)
        <h2 class="mb-1 mt-4 font-semibold">{{ __('vet_visits.states.'.$state) }} ({{ Display::number($rows->count()) }})</h2>
        <ul class="card max-w-3xl divide-y divide-gray-100 !p-0">@foreach ($rows as $visit)@include('vet_visits::partials.row')@endforeach</ul>
    @endforeach
    @if ($old->isNotEmpty())<h2 class="mb-1 mt-6 font-semibold">{{ __('vet_visits.day.old') }}</h2><ul class="card max-w-3xl divide-y divide-gray-100 !p-0">@foreach ($old as $visit)@include('vet_visits::partials.row', ['showDay' => true])@endforeach</ul>@endif
    @if ($again->isNotEmpty())<h2 class="mb-1 mt-6 font-semibold">{{ __('vet_visits.day.again') }}</h2>@include('vet_visits::partials.again')@endif
</x-layouts.panel>
