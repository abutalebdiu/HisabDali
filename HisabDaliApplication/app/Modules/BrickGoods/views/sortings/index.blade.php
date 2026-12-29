{{-- M72.04 All sortings with taking back. Needs $sortings, $mayManage, $costs. Added by hand (batch 43). --}}
@php use App\Modules\Ledger\Support\Money; use App\Support\Display; @endphp
<x-layouts.panel :title="__('brick_goods.sortings')">
    <a href="{{ route('panel.brick_goods.index') }}" class="btn-link !px-0">← {{ __('brick_goods.title') }}</a>
    <h1 class="mb-3 mt-1 text-xl font-semibold sm:text-2xl">{{ __('brick_goods.sortings') }}</h1>
    @if ($sortings->isEmpty())<p class="card max-w-3xl text-gray-600">{{ __('brick_goods.none.sortings') }}</p>
    @else
        <ul class="card max-w-3xl divide-y divide-gray-100 !p-0 text-sm">@foreach ($sortings as $s)<li @class(['px-4 py-3', 'text-gray-500' => ! $s->stands()])>
            <div class="flex justify-between gap-3"><span class="min-w-0"><span class="font-medium">{{ Display::date($s->day) }}</span> <span class="text-gray-600">{{ $s->season->name }}</span><span class="block text-gray-600">{{ $s->lines->map(fn ($l) => $l->good->label().' '.Display::quantity($l->qty))->implode(', ') }}</span>
                <span class="block text-xs text-gray-600">{{ implode(' · ', array_filter([$s->words, $s->creator ? __('brick_seasons.by', ['name' => $s->creator->name]) : null, $s->stands() ? null : (string) $s->voucher->reversal_reason])) }}</span>
                @if ($s->stands() && $s->put_right_paisa !== 0)<span class="block text-xs text-gray-600">{{ $costs ? __('brick_goods.worth_right.line', ['from' => Money::show((int) $s->voucher->total_paisa), 'to' => Money::show((int) $s->voucher->total_paisa + $s->put_right_paisa)]) : __('brick_goods.worth_right.line_quiet') }}</span>@endif</span>
                <span class="shrink-0 text-right"><span @class(['font-semibold', 'line-through' => ! $s->stands()])>{{ Display::quantity($s->good + $s->broken) }}</span>@if ($costs)<span class="block text-xs text-gray-600">{{ Money::show((int) $s->voucher->total_paisa + ($s->stands() ? $s->put_right_paisa : 0)) }}</span>@endif</span></div>
            @if ($mayManage && $s->stands())<div class="mt-1">@include('brick_seasons::partials.undo', ['to' => route('panel.brick_goods.sort.undo', $s), 'id' => (string) $s->id, 'help' => __('brick_goods.help.undo')])</div>@endif</li>@endforeach</ul>
        <div class="mt-3 max-w-3xl">{{ $sortings->links() }}</div>
    @endif
</x-layouts.panel>
