{{-- M39.02 Both sides beside each other, with what is different marked. Needs $rental, $sides, $tank, $ran, $late. Added by hand (batch 24). --}}
@php
    use App\Modules\RentalHandovers\Models\RentalHandover; use App\Modules\RentalHandovers\Support\HandoverWords; use App\Modules\Rentals\Support\RentalWords; use App\Support\Display;
    ['out' => $o, 'back' => $b] = $sides;
    $outThings = collect((array) $o?->things)->keyBy('key');
    $backThings = collect((array) $b?->things)->keyBy('key');
    $worse = $o && $b ? array_column(HandoverWords::worse($o, $b), 'key') : [];
    $diff = 'bg-amber-50';
@endphp
<div class="card overflow-x-auto !p-0">
    <table class="table">
        <thead><tr><th></th><th>{{ __('rental_handovers.out.column') }}</th><th>{{ __('rental_handovers.back.column') }}</th></tr></thead>
        <tbody class="align-top">
            <tr @class([$diff => $late > 0])><th scope="row" class="!bg-transparent">{{ __('rental_handovers.fields.at') }}</th><td>{{ $o ? RentalWords::time($o->at) : '—' }}</td><td>{{ $b ? RentalWords::time($b->at) : '—' }}@if ($late > 0)<span class="block text-xs text-amber-900">{{ __('rental_handovers.late', ['span' => RentalWords::length($late)]) }}</span>@endif</td></tr>
            <tr><th scope="row" class="!bg-transparent">{{ __('rental_handovers.fields.km') }}</th>@foreach ([$o, $b] as $side)<td>@if (! $side)—@elseif ($side->km === null)<span class="text-gray-500">{{ __('rental_handovers.no_meter') }}</span>@else{{ Display::quantity($side->km) }}@endif @if ($loop->last && $ran !== null)<span class="block text-xs text-gray-600">{{ __('rental_handovers.ran', ['km' => Display::quantity($ran)]) }}@if ($rental->km_included !== null) ({{ __('rental_handovers.km_free', ['km' => Display::quantity($rental->km_included)]) }})@endif</span>@endif</td>@endforeach</tr>
            @if ($tank)
                <tr @class([$diff => $o?->fuel !== null && $b?->fuel !== null && $b->fuel < $o->fuel])><th scope="row" class="!bg-transparent">{{ __('rental_handovers.tank.'.$tank) }}</th>@foreach ([$o, $b] as $side)<td>@if ($side)@if ($side->fuel !== null)@include('rental_handovers::partials.gauge', ['level' => $side->fuel])@endif{{ HandoverWords::level($side->fuel) }}@else—@endif</td>@endforeach</tr>
            @endif
            @foreach ($outThings->isNotEmpty() ? $outThings : $backThings as $key => $thing)
                <tr @class([$diff => in_array($key, $worse, true)])><th scope="row" class="!bg-transparent">{{ HandoverWords::thing($thing) }}</th><td>@include('rental_handovers::partials.state', ['thing' => $outThings[$key] ?? null])</td><td>@include('rental_handovers::partials.state', ['thing' => $backThings[$key] ?? null])</td></tr>
            @endforeach
            @foreach (['marks', 'note'] as $field)
                @if ($o?->$field || $b?->$field)<tr @class([$diff => $field === 'marks' && $b?->marks && $b->marks !== $o?->marks])><th scope="row" class="!bg-transparent">{{ __('rental_handovers.fields.'.$field) }}</th><td>{{ $o?->$field ?: '—' }}</td><td>{{ $b?->$field ?: '—' }}</td></tr>@endif
            @endforeach
            @foreach (['giver', 'taker'] as $field)<tr><th scope="row" class="!bg-transparent">{{ __('rental_handovers.fields.'.$field) }}</th><td>{{ $o?->$field ?? '—' }}</td><td>{{ $b?->$field ?? '—' }}</td></tr>@endforeach
            <tr><th scope="row" class="!bg-transparent">{{ __('rental_handovers.customer_said') }}</th>@foreach ([$o, $b] as $side)<td>{{ $side ? ($side->confirmed_name ?? __('rental_handovers.not_said')) : '—' }}</td>@endforeach</tr>
        </tbody>
    </table>
</div>
