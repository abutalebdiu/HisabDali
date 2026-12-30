{{-- M84.04 The figures of a month of one mechanic. Needs what MechanicMonth::of gives. Added by hand (batch 47). --}}
@php use App\Modules\Ledger\Support\Money; use App\Support\Display; @endphp
<dl class="mb-3 grid max-w-3xl grid-cols-2 gap-2 text-sm sm:grid-cols-3">
    <div class="card !p-3"><dt class="text-gray-600">{{ __('garage_commission.figures.works') }}</dt><dd class="text-lg font-semibold">{{ Display::number($works) }}</dd><dd class="text-gray-600">{{ __('garage_commission.in_jobs', ['n' => Display::number($jobs)]) }}</dd></div>
    <div class="card !p-3"><dt class="text-gray-600">{{ __('garage_commission.figures.labour') }}</dt><dd class="text-lg font-semibold tabular-nums">{{ Money::show($labour) }}</dd></div>
    <div class="card !p-3"><dt class="text-gray-600">{{ __('garage_commission.figures.paisa') }}</dt><dd class="text-lg font-semibold tabular-nums">{{ Money::show($paisa) }}</dd>@if ($loose > 0)<dd class="text-gray-600">{{ __('garage_commission.loose.in', ['sum' => Money::show($loose)]) }}</dd>@endif</div>
    @if ($books !== null && ($books['reckoned'] || $books['paid'] || $books['owed']))
        <div class="card !p-3"><dt class="text-gray-600">{{ __('garage_commission.figures.reckoned') }}</dt><dd class="font-semibold tabular-nums">{{ Money::show($books['reckoned']) }}</dd></div>
        <div class="card !p-3"><dt class="text-gray-600">{{ __('garage_commission.figures.paid') }}</dt><dd class="font-semibold tabular-nums">{{ Money::show($books['paid']) }}</dd></div>
        <div class="card !p-3"><dt class="text-gray-600">{{ __('garage_commission.figures.'.($books['owed'] < 0 ? 'ahead' : 'owed')) }}</dt><dd class="font-semibold tabular-nums">{{ Money::show(abs($books['owed'])) }}</dd></div>
    @endif
</dl>
@if (($books['back'] ?? 0) > 0)<p class="mb-3 max-w-3xl text-sm text-amber-900">{{ __('garage_commission.back.open', ['sum' => Money::show($books['back'])]) }}</p>@endif
@if ($waiting > 0)<p class="mb-3 max-w-3xl text-sm text-amber-900">{{ __('garage_commission.waiting', ['n' => Display::number($waiting)]) }}</p>@endif
