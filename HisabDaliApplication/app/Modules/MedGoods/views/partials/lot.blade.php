{{-- M83.02 One batch of a medicine. Needs $med, $lot; $first = it goes out first. Added by hand (batch 46). --}}
@php use App\Modules\MedGoods\Support\Medicines; use App\Support\Display; $left = $lot->daysLeft(); $over = $left !== null && $left < 0; @endphp
<li class="flex items-start justify-between gap-3 py-2.5">
    <span class="min-w-0">@allowed('core.inventory.lot.view')<a href="{{ route('panel.lots.show', $lot) }}" class="underline decoration-gray-300">{{ __('med_goods.lots.lot', ['no' => $lot->lot_no]) }}</a>@else{{ __('med_goods.lots.lot', ['no' => $lot->lot_no]) }}@endallowed
        <span class="block text-xs text-gray-600">{{ $lot->party?->name ?? $med->companyLabel() }}</span>@if ($first ?? false)<span class="inline-block rounded bg-emerald-50 px-2 text-xs text-emerald-800">{{ __('med_goods.lots.first') }}</span>@endif</span>
    <span class="shrink-0 text-right"><span class="block font-medium">{{ Medicines::say($med, $lot->qty_balance) }}</span><span @class(['block text-xs', 'text-rose-700' => $over, 'text-gray-600' => ! $over])>{{ $lot->expires_on ? Display::date($lot->expires_on) : __('med_goods.lots.no_expiry') }}@if ($left !== null && ! $over) · {{ __('med_goods.lots.days_left', ['n' => Display::number($left)]) }}@endif</span></span>
</li>
