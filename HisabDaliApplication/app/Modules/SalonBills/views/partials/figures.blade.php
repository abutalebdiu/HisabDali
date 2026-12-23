{{-- M42.03 Lines and sums of a bill, tried or written. Needs $f (BillForm::figures()). Added by hand (batch 26). --}}
@php use App\Modules\Ledger\Support\Money; use App\Support\Display; @endphp
<ul class="divide-y divide-gray-100 text-sm">
    @foreach ($f['lines'] as $line)
        <li class="flex justify-between gap-3 py-1.5"><span>{{ $line['name'] }}@if ($line['qty']) × {{ Display::quantity($line['qty']) }}@endif @if ($line['staff'])<span class="text-gray-600">· {{ $line['staff'] }}</span>@endif
            @if ($line['package'])<span class="block text-xs text-gray-600">{{ __('salon_bills.show.package_mark', ['name' => $line['package']]) }}</span>@endif</span>
            <span class="shrink-0 text-right tabular-nums">{{ Money::show($line['net']) }}@if ($line['off'] > 0)<span class="block text-xs text-gray-600">{{ __('salon_bills.discount') }} {{ Money::show($line['off']) }}</span>@endif</span></li>
    @endforeach
</ul>
<dl class="mt-2 grid grid-cols-[1fr_auto] gap-x-4 gap-y-1 border-t border-gray-200 pt-2 text-sm">
    @foreach (['discount', 'card', 'vat'] as $key)@if ($f[$key] > 0)<dt class="text-gray-600">{{ __('salon_bills.figures.'.$key) }}</dt><dd class="text-right tabular-nums">{{ Money::show($f[$key]) }}</dd>@endif @endforeach
    <dt class="font-semibold">{{ __('salon_bills.figures.total') }}</dt><dd class="text-right font-semibold tabular-nums">{{ Money::show($f['total']) }}</dd>
    @if ($f['package'] > 0)
        <dt class="text-gray-600">{{ __('salon_bills.figures.package') }}</dt><dd class="text-right tabular-nums">{{ Money::show($f['package']) }}</dd>
        <dt class="font-semibold">{{ __('salon_bills.figures.to_pay') }}</dt><dd class="text-right font-semibold tabular-nums">{{ Money::show($f['to_pay']) }}</dd>
    @endif
</dl>
