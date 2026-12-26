{{-- M58.03 How she stands, in one or two lines. Needs $state (Breeding::state), $knows. Added by hand (batch 35). --}}
@php use App\Support\Display; use Carbon\CarbonImmutable; $d = fn (?string $x) => $x === null ? '' : Display::date(CarbonImmutable::parse($x)); @endphp
<p class="font-semibold">{{ __('dairy_breeding.states.'.$state['state']) }}@if ($state['since'] && $state['state'] !== 'open') <span class="font-normal text-gray-600">({{ __('dairy_breeding.since', ['day' => $d($state['since'])]) }})</span>@endif</p>
@if (in_array($state['state'], ['pregnant', 'dry'], true))
    <p class="text-sm">{{ $state['due'] ? __('dairy_breeding.due', ['day' => $d($state['due'])]) : __('dairy_breeding.no_day') }}</p>
@elseif ($state['state'] === 'served' && $state['due'])<p class="text-sm">{{ __('dairy_breeding.check_from', ['day' => $d($state['due'])]) }}</p>
@elseif ($state['state'] === 'open' && $state['due'])<p class="text-sm">{{ __('dairy_breeding.next_heat', ['day' => $d($state['due'])]) }}</p>@endif
