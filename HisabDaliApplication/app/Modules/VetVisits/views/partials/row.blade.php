{{-- M78.02 One visit in a list. Needs $visit; $money (figures by visit id) and $showDay on wish. Added by hand (batch 45). --}}
@php use App\Modules\Ledger\Support\Money; use App\Support\Display; $sum = ($money ?? [])[(string) $visit->getKey()] ?? null; @endphp
<li class="flex items-center justify-between gap-3 px-4 py-3">
    <a href="{{ route('panel.vet_visits.show', $visit) }}" class="min-w-0 flex-1"><span class="block font-medium">{{ $visit->animalNames() }}</span><span class="block text-sm text-gray-600">{{ $visit->party?->name }}@if ($visit->party?->village), {{ $visit->party->village }}@endif · {{ $visit->label() }}@if ($showDay ?? false) · {{ Display::date($visit->day) }}@endif @if ($visit->atFarm()) · {{ __('vet_visits.places.farm') }}@endif</span></a>
    <span class="shrink-0 text-right text-sm">
        @if ($sum)<span class="block font-semibold tabular-nums">{{ Money::show($sum['total']) }}</span><span @class(['block', 'text-amber-800' => $sum['open'] > 0, 'text-gray-600' => $sum['open'] === 0])>{{ $sum['open'] > 0 ? __('vet_visits.day.owed', ['sum' => Money::show($sum['open'])]) : __('vet_visits.day.paid') }}</span>
        @elseif ($visit->state === 'done' && $visit->free){{ __('vet_visits.day.free') }}
        @elseif ($visit->state === 'done')@allowed('health.vet.visit.record')@allowed('core.sales.sale.create')<a href="{{ route('panel.vet_visits.bill', $visit) }}" class="btn-secondary">{{ __('vet_visits.show.bill') }}</a>@else<span class="text-amber-800">{{ __('vet_visits.day.unbilled') }}</span>@endallowed @else<span class="text-amber-800">{{ __('vet_visits.day.unbilled') }}</span>@endallowed
        @elseif ($visit->isOpen())@allowed('health.vet.visit.record')<span class="flex flex-wrap justify-end gap-2">@if ($visit->state === 'booked')<form method="POST" action="{{ route('panel.vet_visits.step', $visit) }}">@csrf<input type="hidden" name="to" value="here"><button type="submit" class="btn-secondary">{{ __($visit->atFarm() ? 'vet_visits.show.start' : 'vet_visits.show.arrive') }}</button></form>@else<a href="{{ route('panel.vet_visits.edit', $visit) }}" class="btn-secondary">{{ __('vet_visits.form.treatment') }}</a>@endif</span>@else{{ __('vet_visits.states.'.$visit->state) }}@endallowed
        @else<span class="text-gray-500">{{ __('vet_visits.states.'.$visit->state) }}</span>@endif
    </span>
</li>
