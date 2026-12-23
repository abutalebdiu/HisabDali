{{-- M37.06 The filters of the list and of the sums. Needs $action, $filters, $vehicles, $drivers, $words (with the box for words and the state). Added by hand (batch 24). --}}
@php use App\Modules\VehicleIncidents\Models\VehicleIncident; $f = fn (string $key) => __('vehicle_incidents.'.$key); $set = array_filter($filters); @endphp
<details class="card mb-4 !p-3" @if ($set !== []) open @endif>
    <summary class="cursor-pointer text-sm font-medium">{{ $f('filter') }}</summary>
    <form method="GET" action="{{ $action }}" class="mt-3 grid gap-2 sm:grid-cols-2 lg:grid-cols-4" role="search">
        @isset($by)<input type="hidden" name="by" value="{{ $by }}">@endisset
        @if ($words)<input type="search" name="q" value="{{ $filters['q'] }}" class="input" placeholder="{{ $f('search') }}" aria-label="{{ $f('search') }}">@endif
        <select name="kind" class="input" aria-label="{{ $f('fields.kind') }}"><option value="">{{ $f('all_kinds') }}</option>@foreach (VehicleIncident::KINDS as $kind)<option value="{{ $kind }}" @selected($filters['kind'] === $kind)>{{ $f('kinds.'.$kind) }}</option>@endforeach</select>
        @if ($words)<select name="state" class="input" aria-label="{{ $f('all_states') }}"><option value="">{{ $f('all_states') }}</option>@foreach (['open', 'late', 'settled', 'cancelled'] as $state)<option value="{{ $state }}" @selected($filters['state'] === $state)>{{ $f('states.'.$state) }}</option>@endforeach</select>@endif
        <select name="vehicle" class="input" aria-label="{{ $f('fields.asset_id') }}"><option value="">{{ $f('all_vehicles') }}</option>@foreach ($vehicles as $id => $name)<option value="{{ $id }}" @selected($filters['vehicle'] === $id)>{{ $name }}</option>@endforeach</select>
        <select name="driver" class="input" aria-label="{{ $f('fields.driver') }}"><option value="">{{ $f('all_drivers') }}</option>@foreach ($drivers as $id => $name)<option value="{{ $id }}" @selected($filters['driver'] === $id)>{{ $name }}</option>@endforeach</select>
        <input type="date" name="from" value="{{ $filters['from'] }}" class="input" aria-label="{{ $f('from') }}">
        <input type="date" name="to" value="{{ $filters['to'] }}" class="input" aria-label="{{ $f('to') }}">
        <div class="flex gap-2"><button type="submit" class="btn-secondary">{{ $f('filter') }}</button>@if ($set !== [])<a href="{{ $action }}" class="btn-link">{{ $f('clear') }}</a>@endif</div>
    </form>
</details>
