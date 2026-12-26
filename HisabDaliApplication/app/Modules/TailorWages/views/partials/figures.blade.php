{{-- M62.04 The four figures of a tailor. Needs $hand, $week, $plan, $owed, $elsewhere. Added by hand (batch 38). --}}
@php use App\Modules\Ledger\Support\Money; use App\Support\Display; @endphp
<dl class="mb-4 grid max-w-3xl grid-cols-2 gap-2 text-sm sm:grid-cols-4">
    <div class="card !p-3"><dt class="text-gray-600">{{ __('tailor_wages.figures.hand') }}</dt><dd class="text-lg font-semibold">{{ Display::number($hand->count()) }}</dd></div>
    <div class="card !p-3"><dt class="text-gray-600">{{ __('tailor_wages.figures.week') }}</dt><dd class="text-lg font-semibold">{{ Display::number($week) }}</dd></div>
    <div class="card !p-3"><dt class="text-gray-600">{{ __('tailor_wages.figures.ready') }}</dt><dd class="text-lg font-semibold tabular-nums">{{ Money::show($plan['sum']) }}</dd></div>
    <div class="card !p-3"><dt class="text-gray-600">{{ __('tailor_wages.figures.'.($owed < 0 ? 'ahead' : 'owed')) }}</dt><dd class="text-lg font-semibold tabular-nums">{{ Money::show(abs($owed)) }}</dd></div>
</dl>
@if ($elsewhere > 0)<p class="mb-4 max-w-3xl text-sm text-gray-600">{{ __('tailor_wages.elsewhere', ['sum' => Money::show($elsewhere)]) }}</p>@endif
