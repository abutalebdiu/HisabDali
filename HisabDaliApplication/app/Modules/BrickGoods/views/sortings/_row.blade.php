{{-- M72.04 One sorting in a list. Needs $s (BrickSorting with lines.good.item, creator). Added by hand (batch 43). --}}
@php use App\Support\Display; @endphp
<li @class(['px-4 py-3', 'text-gray-500' => ! $s->stands()])><div class="flex justify-between gap-3"><span class="min-w-0"><span class="font-medium">{{ Display::date($s->day) }}</span><span class="block text-gray-600">{{ $s->lines->map(fn ($l) => $l->good->label().' '.Display::quantity($l->qty))->implode(', ') }}</span>
    <span class="block text-xs text-gray-600">{{ implode(' · ', array_filter([$s->words, $s->creator ? __('brick_seasons.by', ['name' => $s->creator->name]) : null, $s->stands() ? null : __('brick_goods.is_undone')])) }}</span></span><span @class(['shrink-0 font-semibold', 'line-through' => ! $s->stands()])>{{ Display::quantity($s->good + $s->broken) }}</span></div>
</li>
