{{-- M85.05 A round in a list. Needs $run, $m (made, or null). Added by hand (batch 47). --}}
@php use App\Modules\Hatchery\Support\HatchWords; use App\Support\Display; @endphp
<li><a href="{{ route('panel.hatchery.rounds.show', $run) }}" @class(['flex items-start justify-between gap-3 px-4 py-3 hover:bg-gray-50', 'text-gray-500' => $run->state === 'cancelled'])>
    <span class="min-w-0"><span class="font-medium">{{ $run->species }} · {{ Display::date($run->day) }}</span><span class="block text-sm text-gray-600">{{ implode(' · ', array_filter([Display::digits((string) $run->operation?->code), $run->spot(), __('hatchery.states.'.$run->state)])) }}</span></span>
    <span class="shrink-0 text-right text-sm">@if (($m['spawn'] ?? 0) > 0)<span class="block font-semibold">{{ __('hatchery.stages.spawn') }} {{ HatchWords::qty($m['spawn'], 'gram') }}</span>@endif @if (($m['fry'] ?? 0) > 0)<span class="block font-semibold">{{ __('hatchery.stages.fry') }} {{ HatchWords::qty($m['fry'], 'piece') }}</span>@endif</span>
</a></li>
