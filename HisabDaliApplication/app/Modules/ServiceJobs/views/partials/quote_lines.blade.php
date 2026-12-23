{{-- M81.07 The lines of one quote, labour and parts apart, with their sums. Needs $quote (with lines). Added by hand (batch 23). --}}
@php use App\Modules\Ledger\Support\Money; use App\Support\Display; $free = fn (int $p) => $p === 0 ? __('service_job.quote.free') : Money::show($p); @endphp
@foreach (['labour' => $quote->labour_paisa, 'part' => $quote->parts_paisa] as $kind => $sum)
    @if (($lines = $quote->lines->where('kind', $kind))->isNotEmpty())
        <p class="mt-3 flex justify-between gap-4 text-sm font-semibold text-gray-900"><span>{{ __('service_job.quote.'.$kind) }}</span><span class="whitespace-nowrap">{{ $free($sum) }}</span></p>
        <ul class="divide-y divide-gray-100 text-sm">
            @foreach ($lines as $line)
                <li class="flex justify-between gap-4 py-1.5">
                    <span class="min-w-0 break-words">{{ $line->name }}@if ((float) $line->qty !== 1.0 || $line->unit) <span class="text-gray-500">{{ Display::quantity($line->qty) }}{{ $line->unit ? ' '.$line->unit : '' }} × {{ Money::show($line->unit_paisa) }}</span>@endif</span>
                    <span class="whitespace-nowrap">{{ $free($line->amount_paisa) }}</span>
                </li>
            @endforeach
        </ul>
    @endif
@endforeach
<p class="mt-2 flex justify-between gap-4 border-t border-gray-300 pt-2 text-base font-bold text-gray-900"><span>{{ __('service_job.quote.total') }}</span><span class="whitespace-nowrap">{{ Money::show($quote->total_paisa) }}</span></p>
@if ($quote->note)<p class="mt-2 whitespace-pre-line break-words rounded-lg bg-gray-50 px-3 py-2 text-sm text-gray-800"><span class="font-medium">{{ __('service_job.quote.note') }}:</span> {{ $quote->note }}</p>@endif
