{{-- M37.06 Accidents and fines (/panel/vehicle_incidents). Needs $rows, $filters, $totals, $sums, $late, $any, $today, $vehicles, $drivers. Added by hand (batch 24). --}}
@php use App\Modules\Ledger\Support\Money; use App\Modules\Vehicles\Support\Vehicles; use App\Support\Display; use Illuminate\Support\Str; @endphp
<x-layouts.panel :title="__('vehicle_incidents.title')">
    <div class="mb-3 flex flex-wrap items-start justify-between gap-3">
        <div><h1 class="text-xl font-semibold sm:text-2xl">{{ __('vehicle_incidents.title') }}</h1><p class="mt-1 max-w-3xl text-sm text-gray-600">{{ __('vehicle_incidents.intro') }}</p></div>
        @allowed('transport.vehicle.incident.manage')
            <div class="flex flex-wrap gap-2"><a href="{{ route('panel.vehicle_incidents.create') }}" class="btn-primary">+ {{ __('vehicle_incidents.new_kind.accident') }}</a><a href="{{ route('panel.vehicle_incidents.create', ['kind' => 'fine']) }}" class="btn-secondary">+ {{ __('vehicle_incidents.new_kind.fine') }}</a></div>
        @endallowed
    </div>
    @if ($late > 0)<p class="mb-3 rounded-lg bg-rose-50 px-3 py-2 text-sm text-rose-800">{{ __('vehicle_incidents.late_note', ['count' => Display::number($late)]) }} <a href="{{ route('panel.vehicle_incidents.index', ['state' => 'late']) }}" class="underline">{{ __('vehicle_incidents.late_show') }}</a></p>@endif

    @if (! $any)
        <p class="card text-gray-600">{{ __('vehicle_incidents.none') }}</p>
    @else
        @include('vehicle_incidents::incidents._filters', ['action' => route('panel.vehicle_incidents.index'), 'words' => true])
        @include('vehicle_incidents::incidents._totals')
        <p class="mb-3 text-sm"><a href="{{ route('panel.vehicle_incidents.sums', array_filter(array_diff_key($filters, ['q' => 1, 'state' => 1]))) }}" class="btn-link !px-0">{{ __('vehicle_incidents.actions.sums') }}</a></p>
        @if ($rows->isEmpty())
            <p class="card text-gray-600">{{ __('ui.no_match') }}</p>
        @else
            <ul class="space-y-2">
                @foreach ($rows as $incident)
                    @php $s = $sums[(string) $incident->getKey()]; @endphp
                    <li class="card !p-4 text-sm">
                        <div class="flex flex-wrap items-start justify-between gap-x-3 gap-y-1">
                            <a href="{{ route('panel.vehicle_incidents.show', $incident) }}" class="text-base font-semibold text-emerald-800 hover:underline">{{ __('vehicle_incidents.kinds.'.$incident->kind) }}: {{ Vehicles::label($incident->vehicle) }}</a>
                            <span class="flex flex-wrap items-center gap-2">@include('vehicle_incidents::partials.state')</span>
                        </div>
                        <p class="text-gray-600">{{ Display::date($incident->day) }}@if ($incident->detail('place')) · {{ $incident->detail('place') }}@endif · {{ $incident->driver?->displayName() ?? __('vehicle_incidents.driver_unknown') }}@if ($incident->photos_count > 0) · {{ __('vehicle_incidents.pictures_count', ['count' => Display::number($incident->photos_count)]) }}@endif</p>
                        @if ($incident->story())<p class="mt-1">{{ Str::limit($incident->story(), 140) }}</p>@endif
                        <p class="mt-1">
                            @if ($s['cost'] > 0){{ __('vehicle_incidents.sums.cost') }} <span class="font-semibold">{{ Money::show($s['cost']) }}</span>@if ($s['share'] > 0) · {{ __('vehicle_incidents.sums.share') }} {{ Money::show($s['share']) }}@endif @if ($s['back'] > 0) · {{ __('vehicle_incidents.sums.back') }} {{ Money::show($s['back']) }}@endif
                            @elseif ($incident->expected_paisa){{ __('vehicle_incidents.sums.expected', ['amount' => Money::show($incident->expected_paisa)]) }}@endif
                        </p>
                    </li>
                @endforeach
            </ul>
            <div class="mt-4">{{ $rows->links() }}</div>
        @endif
    @endif
</x-layouts.panel>
