{{-- M59.03 The weighing of one day: a field for each animal, last time beside it, growth, and who to look at first. Needs what WeightSheet::of gives, $lots, $may, $today, $first. Added by hand (batch 36). --}}
@php
    use App\Support\Display; use Carbon\CarbonImmutable;
    $n = fn ($v) => Display::quantity($v); $day2 = fn (string $d) => Display::date(CarbonImmutable::parse($d)); $kg = fn ($v) => __('fat_weights.kg', ['n' => $n($v)]); $plain = fn (?float $v) => $v === null ? null : rtrim(rtrim(number_format($v, 2, '.', ''), '0'), '.');
@endphp
<x-layouts.panel :title="__('fat_weights.title')">
    <h1 class="mb-1 text-xl font-semibold sm:text-2xl">{{ __('fat_weights.title') }}</h1><p class="mb-3 max-w-2xl text-sm text-gray-600">{{ __('fat_weights.intro') }}</p>
    @include('fat_cattle::partials.nav', ['at' => 'weights'])
    <form method="GET" action="{{ route('panel.fat_weights.index') }}" class="mb-4 flex flex-wrap items-end gap-3">
        <div class="w-44"><x-form.date name="day" :label="__('fat_weights.fields.day')" :value="$day" :min="$first" :max="$today" /></div>
        @if (count($lots) > 0)<div class="w-56"><label class="label" for="lot">{{ __('fat_cattle.fields.lot_id') }}</label><select id="lot" name="lot" class="input"><option value="">{{ __('fat_cattle.all') }}</option>@foreach ($lots as $id => $name)<option value="{{ $id }}" @selected($lot === (string) $id)>{{ $name }}</option>@endforeach</select></div>@endif
        <button class="btn-secondary">{{ __('fat_weights.show') }}</button>
        @if ($last)<p class="text-sm text-gray-600">{{ __('fat_weights.last_time', ['day' => $day2($last)]) }}</p>@endif
    </form>
    @if ($look !== [])
        <section class="card mb-4 max-w-3xl border-amber-300" aria-labelledby="look"><h2 id="look" class="font-semibold">{{ __('fat_weights.look.title') }}</h2>
            <ul class="mt-1 divide-y divide-gray-100 text-sm">@foreach ($look as $id => $l)<li class="py-2"><a class="font-medium text-emerald-800 hover:underline" href="{{ route('panel.fat_cattle.show', $rows[$id]['unit']) }}">{{ $rows[$id]['unit']->asset->name }}</a>: {{ $l['why'] === 'less' ? __('fat_weights.look.less', ['n' => $n(abs($l['step']['gain'])), 'days' => Display::number($l['step']['days'])]) : __('fat_weights.look.slow', ['n' => $n($l['step']['per_day']), 'others' => $n($l['others'])]) }}@if ($l['step']['about']) {{ __('fat_weights.look.about') }}@endif</li>@endforeach</ul>
            <p class="help mt-1">{{ __('fat_weights.look.help') }}</p></section>
    @endif
    @if ($rows === [])<p class="card max-w-xl text-gray-600">{{ __('fat_weights.none') }}</p>
    @else
        <form method="POST" action="{{ route('panel.fat_weights.store') }}" class="max-w-3xl space-y-3" novalidate>@csrf
            <input type="hidden" name="day" value="{{ $day }}">@if ($lot)<input type="hidden" name="lot" value="{{ $lot }}">@endif
            @foreach (['form', 'day', 'rows', 'unit', 'how'] as $f)@error($f)<p class="error" role="alert">{{ $message }}</p>@enderror @endforeach
            @if ($may)<section class="card space-y-3"><div class="flex flex-wrap items-center gap-2 text-sm" role="radiogroup" aria-label="{{ __('fat_weights.fields.how') }}"><span class="font-medium">{{ __('fat_weights.fields.how') }}:</span>@foreach (['scale', 'eye'] as $h)<label class="flex min-h-11 items-center gap-2 rounded-lg border border-gray-200 px-3 py-2"><input type="radio" name="how" value="{{ $h }}" class="h-5 w-5" @checked(old('how', 'scale') === $h)> {{ __('fat_weights.hows.'.$h) }}</label>@endforeach</div>
                <details @if ($errors->has('unit')) open @endif><summary class="cursor-pointer text-sm font-medium text-emerald-700">{{ __('fat_weights.how_to.open') }}</summary><div class="mt-2">@include('fat_cattle::partials.unit')</div></details></section>@endif
            <ul class="space-y-3">
                @foreach ($rows as $id => $r)
                    @php $u = $r['unit']; $now = $r['now']; $byTape = ($now['how'] ?? null) === 'tape'; @endphp
                    <li class="card !p-4"><div class="flex flex-wrap items-start justify-between gap-3">
                        <div class="min-w-0"><a class="text-lg font-semibold text-emerald-800 hover:underline" href="{{ route('panel.fat_cattle.show', $u) }}">{{ $u->asset->name }}</a>
                            <p class="text-sm text-gray-600">@if ($r['before']){{ __('fat_weights.before', ['n' => $n($r['before']['kg']), 'day' => $day2($r['before']['on'])]) }}@if ($r['before']['how']) ({{ __('fat_weights.hows.'.$r['before']['how']) }})@endif @else{{ __('fat_weights.not_yet') }}@endif</p>
                            @if ($r['all']['gain'] !== null)<p class="text-sm text-gray-600">{{ __('fat_weights.since', ['n' => $n($r['all']['gain']), 'days' => Display::number($r['all']['days']), 'day' => $n($r['all']['per_day'])]) }}</p>@endif
                            @if ($now)<p class="text-sm">{{ __('fat_weights.written', ['n' => $n($now['kg'])]) }}@if ($now['how']) ({{ __('fat_weights.hows.'.$now['how']) }})@endif</p>@endif</div>
                        @if ($may && ($r['here'] || $now))
                            <div class="w-full sm:w-64" @if ($r['tape']) data-weigh @endif>
                                <input type="hidden" name="was[{{ $id }}]" value="{{ $plain($now['kg'] ?? null) }}">
                                <x-form.number :name="'rows['.$id.'][kg]'" :label="__('fat_weights.fields.kg')" :value="$byTape ? null : $plain($now['kg'] ?? null)" class="text-lg" />
                                @if ($r['tape'])<details class="mt-1" @if ($byTape || $errors->hasAny(["rows.$id.girth", "rows.$id.length"]) || filled(old("rows.$id.girth"))) open @endif><summary class="cursor-pointer text-sm text-emerald-700">{{ __('fat_weights.by_tape') }}</summary><div class="mt-1 grid grid-cols-2 gap-2"><x-form.number :name="'rows['.$id.'][girth]'" :label="__('fat_weights.fields.girth')" :value="$byTape ? $plain($now['girth']) : null" data-girth /><x-form.number :name="'rows['.$id.'][length]'" :label="__('fat_weights.fields.length')" :value="$byTape ? $plain($now['length']) : null" data-length /></div><p class="text-sm font-semibold text-emerald-800" data-kilos aria-live="polite"></p></details>@endif
                            </div>
                        @endif
                    </div></li>
                @endforeach
            </ul>
            @if ($may)<p class="help">{{ __('fat_weights.help.sheet') }}</p><button type="submit" class="btn-primary w-full justify-center sm:w-auto">{{ __('ui.save') }}</button>@endif
        </form>
    @endif
    <p class="mt-5 flex flex-wrap gap-x-5 gap-y-1 text-sm"><a class="btn-link !px-0" href="{{ route('panel.fat_weights.months', array_filter(['lot' => $lot])) }}">{{ __('fat_weights.months.title') }}</a><a class="btn-link !px-0" href="{{ route('panel.fat_weights.blank', array_filter(['lot' => $lot])) }}">{{ __('fat_weights.blank.open') }}</a><a class="btn-link !px-0" href="{{ route('panel.fat_weights.tape') }}">{{ __('fat_weights.tape.title') }}</a></p>
</x-layouts.panel>
