{{-- M78 The tabs of a vet clinic's visits. $at: day, coming, bills, animals or fees. Added by hand (batch 45). --}}
@php
    use App\Support\Access\Access;
    $tabs = ['day' => ['panel.vet_visits.index', 'health.vet.visit.view'], 'coming' => ['panel.vet_visits.coming', 'health.vet.visit.view'], 'bills' => ['panel.vet_visits.bills', 'health.vet.visit.view'], 'animals' => ['panel.vet_animals.index', 'health.vet.animal.view'], 'fees' => ['panel.vet_fees.index', 'health.vet.fee.manage']];
@endphp
<nav class="mb-4 flex flex-wrap gap-2 text-sm print:hidden" aria-label="{{ __('vet_visits.nav.label') }}">
    @foreach ($tabs as $key => [$route, $may])
        @if (Access::allows($may))<a href="{{ route($route) }}" @if (($at ?? null) === $key) aria-current="page" @endif @class(['rounded-full border px-4 py-2', 'border-emerald-600 bg-emerald-50 font-medium text-emerald-800' => ($at ?? null) === $key, 'border-gray-200 bg-white text-gray-600' => ($at ?? null) !== $key])>{{ __('vet_visits.nav.'.$key) }}</a>@endif
    @endforeach
</nav>
