{{-- M74.04 Batch, how many, rate, sum. Needs $lines (Reckon::month). Added by hand (batch 44). --}}
@php use App\Modules\EduPay\Support\Reckon; use App\Modules\Ledger\Support\Money; @endphp
<ul class="mt-1 space-y-1 text-sm text-gray-700">
    @foreach ($lines as $l)<li class="flex justify-between gap-3"><span class="min-w-0">{{ $l['name'] }}: {{ Reckon::many($l['kind'], $l['n']) }} × {{ Money::show($l['rate_paisa']) }}@if ($l['shared'] !== [])<span class="block text-gray-600">{{ __('edu_pay.shared', ['names' => implode(', ', $l['shared'])]) }}</span>@endif</span><span class="shrink-0 tabular-nums">{{ Money::show($l['sum']) }}</span></li>@endforeach
</ul>
