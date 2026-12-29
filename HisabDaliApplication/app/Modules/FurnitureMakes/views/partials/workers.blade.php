{{-- M71.03, M71.04 Who made the pieces for the showroom, on the page of the entry; names of the staff come with HR. A sum is seen only by who may see wages. Needs $make, $mayWrite. Added by hand (batch 42). --}}
@php
    use App\Modules\Ledger\Support\Money; use App\Modules\WorkWages\Support\Entries; use App\Modules\WorkWages\Support\People; use App\Modules\WorkWages\Support\Works; use App\Support\Access\Access; use App\Support\Access\CurrentBusiness;
    $wb = CurrentBusiness::get(); $did = Entries::of('furniture_run', [(string) $make->getKey()]); $hr = People::hrOn($wb); $seesWage = Access::allows('commerce.furniture.wage.view'); $sets = Access::allows('commerce.furniture.wage.manage'); $locked = $did->contains(fn ($e) => $e->isReckoned());
    $names = $hr && ! $locked && ($mayWrite || $sets) ? People::options($wb, 'furniture') + $did->mapWithKeys(fn ($e) => [(string) $e->party_id => (string) $e->party?->name])->all() : [];
@endphp
@if ($hr || $did->isNotEmpty())
<section class="card mb-4 max-w-3xl text-sm"><h2 class="text-base font-semibold">{{ __('work_wages.makers.title') }}</h2>
    @if ($did->isEmpty())<p class="mt-1 text-gray-600">{{ __('work_wages.makers.none') }}</p>
    @else<ul class="divide-y divide-gray-100">@foreach ($did as $e)<li class="flex justify-between gap-3 py-1.5"><span>{{ implode(', ', array_filter([$e->party?->name, $e->step])) }} <span class="text-gray-600">{{ $e->howMuch() }}</span></span>@if ($seesWage)<span class="shrink-0">@if ($e->amount_paisa !== null){{ Money::show($e->amount_paisa) }}@else<span class="text-amber-900">{{ __('work_wages.no_rate') }}</span>@endif</span>@endif</li>@endforeach</ul>@endif
    @if ($locked)<p class="mt-1 text-gray-600">{{ __('work_wages.makers.locked') }}</p>
    @elseif ($names !== [])
        <details class="mt-2" @if ($errors->has('people*')) open @endif><summary class="cursor-pointer text-emerald-700">{{ __('work_wages.makers.write') }}</summary>
            <form method="POST" action="{{ route('panel.furniture_makes.who', $make) }}" class="mt-2 space-y-3" novalidate>@csrf
                <p class="text-gray-600">{{ __('work_wages.makers.help') }}</p>
                @include('work_wages::partials.people_fields', ['names' => $names, 'steps' => Works::steps($wb, 'furniture'), 'trade' => 'furniture', 'rows' => 2, 'have' => $did, 'sums' => $sets])
                <button type="submit" class="btn-secondary">{{ __('ui.save') }}</button></form></details>
    @endif
</section>
@endif
