{{-- M61.02 One lot: where the sacks lie, slip, another room, a count, what happened. Needs $lot, $rent, $billed, $held, $why, $perSack, $ceiling, $text, $rooms, $today, $off. Added by hand (batch 37). --}}
@php use App\Modules\Ledger\Support\Money; use App\Support\Access\Access; use App\Support\Display; $places = $lot->places->where('sacks', '>', 0); $from = $places->mapWithKeys(fn ($p) => [$p->room_id => $p->room?->name.' ('.Display::number($p->sacks).')'])->all(); $outs = $lot->outLines->filter(fn ($l) => $l->out?->stands()); @endphp
<x-layouts.panel :title="__('cold_lots.slip_n', ['n' => Display::number($lot->slip_no)])">
    <a href="{{ route('panel.cold_lots.index') }}" class="btn-link !px-0">← {{ __('cold_lots.title') }}</a>
    <div class="mb-3 mt-1 flex flex-wrap items-center justify-between gap-2">
        <h1 class="text-xl font-semibold sm:text-2xl">{{ __('cold_lots.slip_n', ['n' => Display::number($lot->slip_no)]) }}</h1>
        @if ($lot->stands())@allowed('agri.rice_mill.storage.manage')<a href="{{ route('panel.cold_lots.edit', $lot) }}" class="btn-link">{{ __('ui.edit') }}</a>@endallowed @endif
    </div>
    @unless ($lot->stands())<p class="card mb-4 text-amber-900" role="note">{{ __('cold_lots.was_undone', ['why' => $lot->undone_why]) }}</p>@endunless
    <section class="card mb-4">
        <p class="text-lg font-semibold"><a href="{{ route('panel.cold_lots.farmer', $lot->party_id) }}" class="underline decoration-gray-300">{{ $lot->party?->name }}</a></p>
        <p>{{ $lot->goodsLabel() }}</p>
        <dl class="mt-3 grid grid-cols-2 gap-3 text-sm sm:grid-cols-4">
            <div><dt class="text-gray-600">{{ __('cold_lots.came') }}</dt><dd class="text-lg font-semibold">{{ __('cold_lots.n_sacks', ['n' => Display::number($lot->sacks)]) }}</dd>@if ($perSack !== null)<dd class="text-gray-600">{{ __('cold_lots.kilos_of', ['all' => Display::quantity($lot->kilos), 'one' => Display::number(round($perSack, 2))]) }}</dd>@endif</div>
            <div><dt class="text-gray-600">{{ __('cold_lots.there') }}</dt><dd class="text-lg font-semibold">{{ __('cold_lots.n_sacks', ['n' => Display::number($lot->left)]) }}</dd>@if ($off > 0)<dd class="text-gray-600">{{ __('cold_lots.off_n', ['n' => Display::number($off)]) }}</dd>@endif</div>
            <div><dt class="text-gray-600">{{ __('cold_lots.fields.in_on') }}</dt><dd>{{ Display::date($lot->in_on) }}</dd><dd class="text-gray-600">{{ $lot->season->name }}, {{ __('cold_lots.until', ['day' => Display::date($lot->season->ends_on)]) }}</dd></div>
            <div><dt class="text-gray-600">{{ __('cold_lots.rent_of_sack') }}</dt><dd>{{ $rent === null ? __('cold_lots.rent_none') : Money::show($rent) }}</dd></div>
        </dl>
        @if ($lot->mark || $lot->note)<p class="mt-3 text-sm">@if ($lot->mark){{ __('cold_lots.fields.mark') }}: {{ $lot->mark }}@endif @if ($lot->mark && $lot->note) · @endif {{ $lot->note }}</p>@endif
        @if ($ceiling)<p class="mt-3 text-sm text-gray-700" role="note">{{ $ceiling }}</p>@endif
        @if ($held > 0)<p class="mt-3 text-sm text-amber-900" role="note">{{ __('cold_lots.held', ['n' => Display::number($held), 'why' => $why]) }}</p>@endif
    </section>
    @if ($lot->stands())
        <div class="mb-4 grid grid-cols-2 gap-2 sm:flex sm:flex-wrap">
            @if ($lot->left > 0)@allowed('agri.rice_mill.storage.record')<a href="{{ route('panel.cold_outs.create', ['party' => $lot->party_id, 'lot' => $lot]) }}" class="btn-primary !py-3">{{ __('cold_lots.nav.outs') }}</a>@endallowed @endif
            <a href="{{ route('panel.cold_lots.slip', $lot) }}" class="btn-secondary !py-3" target="_blank" rel="noopener">{{ __('cold_lots.slip.print') }}</a>
            @allowed('agri.rice_mill.storage.record')
            <form method="POST" action="{{ route('panel.cold_lots.again', $lot) }}" class="contents">@csrf<button type="submit" class="btn-secondary !py-3">{{ __('cold_lots.slip.lost') }}</button></form>
            <a href="{{ route('panel.cold_lots.create', ['party' => $lot->party_id]) }}" class="btn-secondary !py-3">{{ __('cold_lots.another') }}</a>
            @endallowed
        </div>
        @if ($lot->slip_copies > 0)<p class="mb-4 text-sm text-gray-600">{{ __('cold_lots.slip.copied', ['n' => Display::number($lot->slip_copies)]) }}</p>@endif
        @if ($places->isNotEmpty())
            <h2 class="mb-2 text-lg font-semibold">{{ __('cold_lots.lies') }}</h2>
            <ul class="card mb-4 divide-y divide-gray-100 !py-1">@foreach ($places as $p)<li class="flex justify-between gap-3 py-2"><span>{{ $p->room?->name }}@if ($p->place)<span class="text-sm text-gray-600">, {{ $p->place }}</span>@endif</span><span class="font-semibold">{{ __('cold_lots.n_sacks', ['n' => Display::number($p->sacks)]) }}</span></li>@endforeach</ul>
        @endif
        @allowed('agri.rice_mill.storage.record')
        <div class="mb-4 grid gap-3 sm:grid-cols-2 sm:items-start">
            @if ($places->isNotEmpty() && $rooms->count() > 1)
                <details class="card" @if ($errors->hasAny(['to_room_id', 'from_room_id', 'moved_on', 'over'])) open @endif><summary class="cursor-pointer font-semibold">{{ __('cold_lots.move') }}</summary>
                    <form method="POST" action="{{ route('panel.cold_lots.move', $lot) }}" class="mt-3 space-y-3" novalidate>@csrf
                        <x-form.select name="from_room_id" :label="__('cold_lots.fields.from_room_id')" :options="$from" required />
                        <x-form.select name="to_room_id" :label="__('cold_lots.fields.to_room_id')" :options="$rooms->mapWithKeys(fn ($r) => [(string) $r->getKey() => $r->name.($r->free === null ? '' : ' ('.__('cold_lots.free_n', ['n' => Display::number($r->free)]).')')])->all()" required />
                        <x-form.number name="sacks" id="move_sacks" :label="__('cold_lots.fields.sacks')" :value="$places->first()->sacks" :decimals="0" required />
                        <x-form.text name="place" :label="__('cold_lots.fields.place')" maxlength="120" />
                        @if ($errors->has('over') || old('over'))<x-form.checkbox name="over" :label="__('cold_lots.fields.over')" />@endif
                        <x-form.date name="moved_on" :label="__('cold_lots.fields.moved_on')" :value="$today" :max="$today" required />
                        <button type="submit" class="btn-primary">{{ __('cold_lots.move') }}</button>
                    </form></details>
            @endif
            <details class="card" @if ($errors->hasAny(['word', 'kind', 'counted_on'])) open @endif><summary class="cursor-pointer font-semibold">{{ __('cold_lots.count') }}</summary>
                <form method="POST" action="{{ route('panel.cold_lots.count', $lot) }}" class="mt-3 space-y-3" novalidate>@csrf
                    <x-form.select name="kind" :label="__('cold_lots.fields.kind')" :options="array_diff_key((array) __('cold_lots.kinds'), $off > 0 ? [] : ['found' => 1])" required />
                    <x-form.select name="room_id" id="count_room" :label="__('cold_lots.fields.room_id')" :options="$from + $rooms->pluck('name', 'id')->all()" required />
                    <x-form.number name="sacks" id="count_sacks" :label="__('cold_lots.fields.sacks')" :decimals="0" required />
                    <x-form.text name="word" :label="__('cold_lots.fields.word')" maxlength="200" required />
                    <x-form.date name="counted_on" :label="__('cold_lots.fields.counted_on')" :value="$today" :max="$today" required />
                    <p class="text-sm text-gray-600">{{ __('cold_lots.help.count') }}</p>
                    <button type="submit" class="btn-primary">{{ __('ui.save') }}</button>
                </form></details>
        </div>
        @endallowed
    @endif
    @if ($outs->isNotEmpty() || $lot->moves->isNotEmpty() || $lot->counts->isNotEmpty())
        <h2 class="mb-2 text-lg font-semibold">{{ __('cold_lots.history') }}</h2>
        <ul class="card mb-4 divide-y divide-gray-100 !py-1 text-sm">
            @foreach ($outs as $l)<li class="flex justify-between gap-3 py-2"><a href="{{ route('panel.cold_outs.show', $l->out_id) }}" class="underline decoration-gray-300">{{ __('cold_lots.went', ['no' => Display::number($l->out->out_no), 'who' => $l->out->taken_by ?: __('cold_outs.self')]) }}</a><span class="shrink-0">{{ __('cold_lots.n_sacks', ['n' => Display::number($l->sacks)]) }}, {{ Display::date($l->out->out_on) }}</span></li>@endforeach
            @foreach ($lot->moves as $m)<li class="flex justify-between gap-3 py-2"><span>{{ __('cold_lots.carried', ['from' => $m->from?->name, 'to' => $m->to?->name]) }}</span><span class="shrink-0">{{ __('cold_lots.n_sacks', ['n' => Display::number($m->sacks)]) }}, {{ Display::date($m->moved_on) }}</span></li>@endforeach
            @foreach ($lot->counts as $c)<li class="flex justify-between gap-3 py-2"><span>{{ __('cold_lots.kinds.'.$c->kind) }}: {{ $c->word }} ({{ $c->room?->name }})</span><span class="shrink-0">{{ __('cold_lots.n_sacks', ['n' => Display::number($c->sacks)]) }}, {{ Display::date($c->counted_on) }}</span></li>@endforeach
        </ul>
        @if ($lot->counts->isNotEmpty())<p class="mb-4 text-sm text-gray-600">{{ __('cold_lots.help.count') }}</p>@endif
    @endif
    @if ($lot->stands())<section class="card max-w-xl">@include('cold_lots::partials.copy', ['id' => 'cold_slip_text', 'text' => $text])</section>@endif
</x-layouts.panel>
