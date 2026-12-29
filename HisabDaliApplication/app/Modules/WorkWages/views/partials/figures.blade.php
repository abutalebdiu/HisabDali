{{-- M70.03, M71.03, M72.03 The figures of one person. Needs $plan, $owed, $elsewhere. Added by hand (batch 42). --}}
@php use App\Modules\Ledger\Support\Money; use App\Support\Display; @endphp
<dl class="mb-4 grid max-w-3xl grid-cols-2 gap-2 text-sm sm:grid-cols-3">
    <div class="card !p-3"><dt class="text-gray-600">{{ __('work_wages.figures.entries') }}</dt><dd class="text-lg font-semibold">{{ Display::number($plan['n']) }}</dd></div>
    <div class="card !p-3"><dt class="text-gray-600">{{ __('work_wages.figures.ready') }}</dt><dd class="text-lg font-semibold tabular-nums">{{ Money::show($plan['sum']) }}</dd></div>
    <div class="card !p-3"><dt class="text-gray-600">{{ __('work_wages.figures.'.($owed < 0 ? 'ahead' : 'owed')) }}</dt><dd class="text-lg font-semibold tabular-nums">{{ Money::show(abs($owed)) }}</dd></div>
</dl>
@if ($elsewhere > 0)<p class="mb-4 max-w-3xl text-sm text-gray-600">{{ __('work_wages.elsewhere', ['sum' => Money::show($elsewhere)]) }}</p>@endif
