{{-- M28.02 The weather of one day in one line for each place. Needs $sky, $many (more than one place). Added by hand (batch 25). --}}
@php use App\Modules\Weather\Support\DayForecast; @endphp
@foreach ($sky as $one)
    @php $d = $one['day']; @endphp
    <p @class(['text-sm', 'text-rose-700' => $d->warning !== null, 'text-gray-600' => $d->warning === null])>
        @if ($many){{ $one['place'] }}: @endif<span class="font-medium">{{ $d->codeLabel() }}</span>@if ($d->rain_chance !== null) · {{ __('crop_alerts.agenda.rain', ['chance' => DayForecast::show($d->rain_chance)]) }}@endif @if ($d->min !== null && $d->max !== null) · {{ __('crop_alerts.agenda.temperature', ['min' => DayForecast::show($d->min), 'max' => DayForecast::show($d->max)]) }}@endif
    </p>
@endforeach
