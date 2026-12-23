{{-- M37.06 What it cost and who bears it. Needs $totals (cost, share, back, own). Added by hand (batch 24). --}}
@php use App\Modules\Ledger\Support\Money; @endphp
<dl class="mb-3 grid grid-cols-2 gap-2 text-sm sm:grid-cols-4">
    @foreach (['cost', 'share', 'back', 'own'] as $key)<div class="card !p-3"><dt class="text-gray-600">{{ __('vehicle_incidents.sums.'.$key) }}</dt><dd @class(['text-lg font-semibold', 'text-rose-700' => $key === 'own' && $totals[$key] > 0])>{{ Money::show($totals[$key]) }}</dd></div>@endforeach
</dl>
