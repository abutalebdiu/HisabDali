{{-- M45.04 Papers of materials as a list. Needs $papers, with lines, items, sites and stores loaded. Added by hand (batch 28). --}}
@php use App\Modules\Stock\Support\StockQty; use App\Support\Access\CurrentBusiness; use App\Support\Display; $shown = 3; @endphp
<ul class="card divide-y divide-gray-100 p-0">
    @foreach ($papers as $paper)
        <li><a href="{{ route('panel.con_materials.papers.show', $paper) }}" @class(['block px-4 py-3 hover:bg-gray-50', 'opacity-60' => ! $paper->isDone()])>
            <span class="flex items-start justify-between gap-3"><span @class(['font-medium', 'line-through' => ! $paper->isDone()])>{{ $paper->number() }}</span><span class="shrink-0 text-sm text-gray-600">{{ Display::date($paper->day) }}</span></span>
            <span class="block text-sm text-gray-700">{{ $paper->isCarried() ? __('con_materials.papers.from_to', ['from' => $paper->fromStore->name, 'to' => $paper->toStore->name]) : __('con_materials.kinds.'.$paper->kind).' · '.$paper->project->name }}@if (! $paper->isDone()) · {{ __('con_materials.papers.undone') }}@endif</span>
            <span class="block text-sm text-gray-600">{{ $paper->lines->take($shown)->map(fn ($l) => $l->item->name.' '.StockQty::text($l->item, (string) ($paper->kind === 'count' ? $l->counted_base : $l->qty_base), CurrentBusiness::get()))->implode(', ') }}@if ($paper->lines->count() > $shown), {{ __('con_materials.papers.more', ['n' => Display::number($paper->lines->count() - $shown)]) }}@endif</span>
        </a></li>
    @endforeach
</ul>
