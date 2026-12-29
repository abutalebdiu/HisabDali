{{-- M72.01 One round of the kiln: loaded, the fire, what came out day by day, closing it when less came out. Needs $lot, $out (good, broken), $left, $today, $mayWrite, $mayManage. Added by hand (batch 42). --}}
@php use App\Support\Display; $n = fn (int $v) => Display::quantity($v); $name = __('brick_seasons.round_n', ['n' => $n($lot->number)]); $gone = $out['good'] + $out['broken']; $short = $lot->closed_on ? $lot->qty - $gone : 0; @endphp
<x-layouts.panel :title="$name">
    <a href="{{ route('panel.brick_seasons.show', ['season' => $lot->season_id, 'tab' => 'lots']) }}" class="btn-link !px-0">← {{ $lot->season->name }}</a>
    <div class="mb-3 mt-1 flex flex-wrap items-start justify-between gap-3">
        <div><h1 class="text-xl font-semibold sm:text-2xl">{{ $name }}</h1>
            <p class="text-sm text-gray-600">{{ implode(' · ', array_filter([__('brick_seasons.kinds.load').' '.Display::date($lot->day), $lot->party?->name, $lot->fire_on ? __('brick_seasons.fire.on', ['day' => Display::date($lot->fire_on)]) : __('brick_seasons.fire.none'), $lot->out_on ? __('brick_seasons.fire.to', ['day' => Display::date($lot->out_on)]) : null, $lot->creator ? __('brick_seasons.by', ['name' => $lot->creator->name]) : null])) }}</p></div>
        @if ($mayWrite && $left > 0)<a href="{{ route('panel.brick_seasons.out', ['lot' => $lot->id]) }}" class="btn-primary">{{ __('brick_seasons.buttons.out') }}</a>@endif
    </div>
    @unless ($lot->stands())<p class="card mb-3 max-w-3xl border-red-200 bg-red-50 text-sm text-red-800">{{ __('brick_seasons.undone_why', ['reason' => $lot->undo_reason]) }}</p>@endunless
    @if ($lot->words)<p class="card mb-3 max-w-3xl text-sm text-gray-700">{{ $lot->words }}</p>@endif
    <dl class="mb-3 grid max-w-3xl grid-cols-2 gap-2 sm:grid-cols-4">@foreach ([[__('brick_seasons.lot.loaded'), $lot->qty], [__('brick_seasons.figures.good'), $out['good']], [__('brick_seasons.figures.broken'), $out['broken']], [__('brick_seasons.lot.left'), $left]] as [$label, $v])<div class="card !p-3"><dt class="text-xs text-gray-600">{{ $label }}</dt><dd class="text-lg font-semibold">{{ $n($v) }}</dd></div>@endforeach</dl>
    @if ($lot->stands() && $left === 0)<p class="mb-3 max-w-3xl text-sm">{{ $short > 0 ? __('brick_seasons.lot.short', ['n' => $n($short)]).' '.__('brick_seasons.reason_line', ['reason' => $lot->close_reason]) : __('brick_seasons.lot.all_out') }} {{ __('brick_seasons.lot.good_percent', ['n' => Display::quantity(round($out['good'] * 1000 / $lot->qty) / 10)]) }}</p>@endif

    @if ($mayWrite && $lot->closed_on === null)
        <details class="card mb-4 max-w-3xl" @if ($errors->hasAny(['fire_on', 'out_on'])) open @endif><summary class="cursor-pointer font-medium text-emerald-700">{{ __('brick_seasons.fire.title') }}</summary>
            <form method="POST" action="{{ route('panel.brick_seasons.lot.fire', $lot) }}" class="mt-2 grid gap-3 sm:grid-cols-3 sm:items-end">@csrf<x-form.date name="fire_on" :label="__('brick_seasons.fields.fire_on')" :value="$lot->fire_on?->toDateString()" :max="$today" /><x-form.date name="out_on" :label="__('brick_seasons.fields.out_on')" :value="$lot->out_on?->toDateString()" :max="$today" /><button type="submit" class="btn-secondary justify-center">{{ __('brick_seasons.buttons.save') }}</button></form></details>
    @endif

    <section class="mb-4 max-w-3xl"><h2 class="mb-2 font-semibold">{{ __('brick_seasons.lot.outs') }}</h2>
        @if ($lot->outs->isEmpty())<p class="card text-sm text-gray-600">{{ __('brick_seasons.none.outs') }}</p>
        @else
            <ul class="card divide-y divide-gray-100 !p-0 text-sm">@foreach ($lot->outs as $o)<li @class(['px-4 py-3', 'text-gray-500' => ! $o->stands()])><div class="flex justify-between gap-3"><span class="min-w-0"><span class="font-medium">{{ Display::date($o->day) }}</span><span class="block text-gray-600">{{ implode(' · ', array_filter([$o->party?->name, $o->words, $o->creator ? __('brick_seasons.by', ['name' => $o->creator->name]) : null, $o->stands() ? null : __('brick_seasons.undone_why', ['reason' => $o->undo_reason])])) }}</span></span>
                <span @class(['shrink-0 text-right', 'line-through' => ! $o->stands()])><span class="font-semibold">{{ $n($o->good) }}</span>@if ($o->broken > 0)<span class="block text-gray-600">{{ __('brick_seasons.figures.broken') }} {{ $n($o->broken) }}</span>@endif</span></div>
                @if ($mayManage && $o->stands() && $lot->closed_on === null)<div class="mt-1">@include('brick_seasons::partials.undo', ['to' => route('panel.brick_seasons.out.undo', $o), 'id' => (string) $o->id])</div>@endif</li>@endforeach</ul>
        @endif
    </section>

    @if ($mayManage)
        <section class="max-w-3xl space-y-3 text-sm">
            @if ($lot->closed_on !== null)<form method="POST" action="{{ route('panel.brick_seasons.lot.open', $lot) }}">@csrf<button type="submit" class="btn-secondary">{{ __('brick_seasons.lot.open') }}</button></form>
            @elseif ($left > 0)
                <details class="card" @if ($errors->has('reason') && old('at') === 'close') open @endif><summary class="cursor-pointer font-medium">{{ __('brick_seasons.lot.close') }}</summary><form method="POST" action="{{ route('panel.brick_seasons.lot.close', $lot) }}" class="mt-2 max-w-md space-y-2">@csrf<input type="hidden" name="at" value="close"><p>{{ __('brick_seasons.lot.close_help', ['n' => $n($left)]) }}</p><x-form.text name="reason" id="close_reason" :label="__('brick_seasons.fields.reason')" maxlength="300" required /><button type="submit" class="btn-primary">{{ __('brick_seasons.lot.close') }}</button></form></details>
            @endif
            @if ($gone === 0 && $lot->closed_on === null)<div class="card">@include('brick_seasons::partials.undo', ['to' => route('panel.brick_seasons.lot.undo', $lot), 'id' => (string) $lot->id])</div>@endif
        </section>
    @endif
</x-layouts.panel>
