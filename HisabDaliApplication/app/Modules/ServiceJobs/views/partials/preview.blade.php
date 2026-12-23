{{-- M81.06 What the bill would be if the job ended now. Needs $preview (ServiceBills\Support\Bills::preview), $title and $none (words when there is nothing to pay). Added by hand (batch 23). --}}
@php use App\Modules\Ledger\Support\Money; use App\Support\Display; $en = app()->getLocale() === 'en'; @endphp
@if ((int) $preview['total_paisa'] === 0)
    <p class="mt-3 rounded-lg bg-gray-50 px-3 py-2 text-sm text-gray-800">{{ $none }}</p>
@else
    <div class="mt-3 rounded-lg bg-gray-50 px-3 py-2 text-sm text-gray-900">
        <p class="flex justify-between gap-4 font-bold"><span>{{ $title }}</span><span class="whitespace-nowrap">{{ Money::show((int) $preview['total_paisa']) }}</span></p>
        <ul class="mt-1">
            @foreach ($preview['lines'] as $line)
                <li class="flex justify-between gap-4 py-0.5 text-gray-700"><span class="min-w-0 break-words">{{ $en && filled($line['name_en']) ? $line['name_en'] : $line['name_bn'] }}@if ((float) $line['qty'] !== 1.0) <span class="text-gray-500">{{ Display::quantity($line['qty']) }} × {{ Money::show((int) $line['unit_paisa']) }}</span>@endif</span><span class="whitespace-nowrap">{{ Money::show((int) $line['amount_paisa']) }}</span></li>
            @endforeach
        </ul>
    </div>
@endif
