{{-- M67.02 Batches as a list. Needs $batches (item.baseUnit, maker; with $money also voucher), $money, $none (words), $days (show the day). Added by hand (batch 40). --}}
@php use App\Modules\Ledger\Support\Money; use App\Support\Display; @endphp
@if ($batches->isEmpty())<p class="card text-gray-600">{{ $none }}</p>
@else
    <ul class="card divide-y divide-gray-100 !p-0">
        @foreach ($batches as $r)
            <li><a href="{{ route('panel.bake_batches.show', $r) }}" @class(['flex items-start justify-between gap-3 px-4 py-3 hover:bg-gray-50', 'text-gray-500' => ! $r->isDone()])>
                <span class="min-w-0"><span class="font-medium">{{ $r->item?->name }}</span><span class="block text-sm text-gray-600">{{ implode(' · ', array_filter([$days ? Display::date($r->day) : null, $r->maker?->name, $r->note, $r->isDone() ? null : __('bake_batches.undone')])) }}</span></span>
                <span class="shrink-0 text-right"><span @class(['font-semibold', 'line-through' => ! $r->isDone()])>{{ Display::quantity($r->qty) }} {{ $r->item?->unitSymbol() }}</span>@if ($money && $r->isDone())<span class="block text-sm text-gray-600">{{ Money::show((int) $r->voucher?->subtotal_paisa) }}</span>@endif</span>
            </a></li>
        @endforeach
    </ul>
@endif
