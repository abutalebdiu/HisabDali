{{-- M47.04 One line of what was earned. Needs $e (with project); $undo true shows taking back. Added by hand (batch 29). --}}
@php use App\Modules\FreeTeam\Support\Earnings; use App\Modules\Ledger\Support\Money; use App\Support\Display; $off = $undo !== null && ! $e->stands(); @endphp
<li class="py-2"><div class="flex justify-between gap-3"><span class="min-w-0"><span class="font-medium">{{ Display::date($e->on_day) }}</span> · {{ ($own ?? false) ? $e->project?->name : $e->project?->shownName() }}
    <span class="block text-gray-600">@if ($e->basis === 'hours'){{ __('free_team.earned.hours', ['time' => Earnings::time($e->minutes), 'rate' => Money::show($e->hour_paisa)]) }}@if ($e->what) · {{ $e->what }}@endif @elseif ($e->basis === 'percent'){{ $e->what }}: {{ __('free_team.earned.percent', ['n' => Display::quantity($e->percent_bp / 100), 'sum' => Money::show($e->base_paisa)]) }}@else{{ $e->what }}@endif</span>
    @if ($e->over_reason)<span class="block text-xs text-amber-800">{{ __('free_team.earned.over') }}: {{ $e->over_reason }}</span>@endif
    @if ($off)<span class="block text-xs text-red-700">{{ __('free_team.undone') }}</span>@endif</span>
    <span @class(['shrink-0 tabular-nums', 'text-gray-400 line-through' => $off])>{{ Money::show($e->amount_paisa) }}</span></div>
    @if ($undo && ! $off)@include('free_team::partials.undo', ['action' => route('panel.free_team.earn.undo', $e), 'title' => __('free_team.buttons.undo'), 'id' => $e->getKey()])@endif</li>
