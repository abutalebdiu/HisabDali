{{-- M73.02 What was taken by whom on a day. Needs $takings. Added by hand (batch 43). --}}
@php use App\Modules\CoopSavings\Support\SheetList; use App\Support\Display; @endphp
<ul class="divide-y divide-gray-100 text-sm">@foreach ($takings as $t)<li class="flex justify-between gap-3 py-1.5"><span>{{ $t['name'] }}<span class="block text-xs text-gray-600">{{ $t['account'] }} · {{ $w('edu_fees.receipts_n', ['n' => Display::number($t['n'])]) }}</span></span><span class="tabular-nums">{{ SheetList::sum($t['paisa']) }}</span></li>@endforeach</ul>
