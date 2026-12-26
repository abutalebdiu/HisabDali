{{-- M30.02 Records as a list. Needs $records; $who shows for which one. Added by hand (batch 25). --}}
@php use App\Modules\Ledger\Support\Money; use App\Support\Display; $who ??= false; $seesCost = \App\Modules\Livestock\Support\StockPick::seesCost(); @endphp
<ul class="divide-y divide-gray-100 text-sm">
    @foreach ($records as $r)
        <li @class(['py-2', 'text-gray-400 line-through' => $r->isCancelled()])>
            <a href="{{ route('panel.livestock.records.show', $r) }}" class="flex items-start justify-between gap-3 hover:underline">
                <span class="min-w-0"><span class="font-medium">{{ __('livestock.records.'.$r->kind) }}</span> @include('livestock::partials.what')@if ($who)<span class="block text-xs text-gray-600">{{ $r->batch ? $r->unitRow->asset->name.': '.$r->batch->operation->title : $r->unitRow->label() }}</span>@elseif ($r->relationLoaded('batch') && $r->batch)<span class="block text-xs text-gray-600">{{ $r->batch->operation->title }}</span>@endif</span>
                <span class="shrink-0 text-right"><span class="block text-xs text-gray-600">{{ Display::date($r->done_on) }}</span>@if ($seesCost && $r->cost_paisa){{ Money::show($r->cost_paisa) }}@endif</span>
            </a>
        </li>
    @endforeach
</ul>
