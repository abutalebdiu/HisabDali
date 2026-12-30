{{-- M85.05 Fry that went into an own pond, with the cycle. Needs $m (move with batch), $money. Added by hand (batch 47). --}}
@php
    use App\Modules\Hatchery\Support\HatchWords; use App\Modules\Ledger\Support\Money; use App\Support\Display;
    $name = $m->batch ? $m->batch->unit?->asset?->name.': '.$m->batch->operation?->title : '';
    $url = $m->batch && Route::has('panel.fish_cycles.show') && \App\Support\Access\Access::allows('agri.livestock.unit.view') ? route('panel.fish_cycles.show', $m->batch) : null;
@endphp
<li class="flex justify-between gap-3 py-2 text-sm"><span>{{ Display::date($m->day) }} · @if ($url)<a class="btn-link !px-0" href="{{ $url }}">{{ __('hatchery.into', ['name' => $name]) }}</a>@else{{ __('hatchery.into', ['name' => $name]) }}@endif @if ($money && $m->worth_paisa)<span class="block text-gray-600">{{ __('hatchery.worth', ['sum' => Money::show($m->worth_paisa)]) }}</span>@endif</span><span class="shrink-0 font-semibold">{{ HatchWords::qty(-$m->qty, 'piece') }}</span></li>
