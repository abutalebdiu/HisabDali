{{-- M55.01 One unit in a list. Needs $unit, $may; $inHouse (true = leave out the name of the house). Added by hand (batch 33). --}}
@php
    use App\Modules\Properties\Models\RentUnit; use App\Modules\Properties\Support\RentLists; use App\Support\Display;
    $state = $unit->state(); $since = $unit->stateSince(); $days = RentLists::days($since);
@endphp
<li><a href="{{ route('panel.rent_units.show', $unit) }}" class="flex items-center gap-3 px-4 py-3 hover:bg-gray-50">
    <strong class="w-20 shrink-0 break-words text-base text-emerald-800">{{ $unit->label() }}</strong>
    <span class="min-w-0 flex-1 text-sm">@if ($may['tenant'] && $state === RentUnit::LET)<span class="block">{{ $unit->tenanciesNow->map(fn ($t) => $t->party?->name)->implode(', ') }}</span>@endif<span class="block text-gray-600">{{ implode(' · ', array_filter([empty($inHouse) ? $unit->house?->label() : null, $unit->kindLabel(), $unit->floorLabel(), $unit->sq_ft ? __('rent_units.size', ['n' => Display::number($unit->sq_ft)]) : null])) }}</span></span>
    <span class="shrink-0 text-right text-xs"><span @class(['inline-block rounded-full px-2 py-0.5', 'bg-emerald-50 text-emerald-800' => $state === RentUnit::LET, 'bg-amber-50 text-amber-900' => $state === RentUnit::EMPTY, 'bg-gray-100 text-gray-700' => ! in_array($state, [RentUnit::LET, RentUnit::EMPTY], true)])>{{ $unit->stateLabel() }}</span>@if ($since)<span class="mt-0.5 block text-gray-600">{{ __('rent_units.since', ['date' => Display::date($since)]) }}</span>@if ($state === RentUnit::EMPTY && $days > 0)<span class="block text-gray-600">{{ __('rent_units.days', ['n' => Display::number($days)]) }}</span>@endif @endif</span>
</a></li>
