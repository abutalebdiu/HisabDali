{{-- M58.03 The cows by what comes next. Needs $lists (BreedingList::of), $mayWrite. Added by hand (batch 35). --}}
@php
    use App\Support\Display; use Carbon\CarbonImmutable;
    $day = fn (?string $d) => $d === null ? '' : Display::date(CarbonImmutable::parse($d)); $n = fn (int $i) => Display::number(abs($i));
    $in = fn (int $i) => $i === 0 ? __('dairy_breeding.today') : __($i > 0 ? 'dairy_breeding.in_days' : 'dairy_breeding.days_ago', ['n' => $n($i)]);
    $go = fn ($cow) => route('panel.dairy_breeding.show', $cow); $empty = collect($lists)->every(fn ($l) => $l === []);
@endphp
<x-layouts.panel :title="__('dairy_breeding.title')">
    <h1 class="mb-3 text-xl font-semibold sm:text-2xl">{{ __('dairy_breeding.title') }}</h1>
    @includeIf('dairy_cows::partials.nav', ['at' => 'breeding'])
    @if ($empty)
        <p class="card max-w-2xl text-gray-600">{{ __('dairy_breeding.no_cows') }}@if (Route::has('panel.dairy_cows.index')) <a href="{{ route('panel.dairy_cows.index') }}" class="underline">{{ __('dairy_breeding.to_cows') }}</a>@endif</p>
    @endif
    @if ($lists['soon'] !== [])
        <section class="card mb-4 border-amber-300" aria-labelledby="b-soon"><h2 id="b-soon" class="font-semibold">{{ __('dairy_breeding.lists.soon') }}</h2>
            <ul class="divide-y divide-gray-100">@foreach ($lists['soon'] as $r)<li><a href="{{ $go($r['cow']) }}" class="flex items-center justify-between gap-3 py-3"><span><span class="font-medium">{{ $r['cow']->asset->name }}</span><span class="block text-sm text-gray-700">{{ __('dairy_breeding.days.'.$r['step']) }}</span></span><span class="shrink-0 text-right text-sm">{{ $day($r['on']) }}<span class="block text-xs text-gray-600">{{ $in($r['in']) }}</span></span></a></li>@endforeach</ul></section>
    @endif
    <div class="grid gap-4 lg:grid-cols-2">
        @if ($lists['calving'] !== [])
            <section class="card" aria-labelledby="b-calving"><h2 id="b-calving" class="font-semibold">{{ __('dairy_breeding.lists.calving', ['n' => $n(count($lists['calving']))]) }}</h2>
                <ul class="divide-y divide-gray-100">@foreach ($lists['calving'] as $r)<li><a href="{{ $go($r['cow']) }}" class="flex items-center justify-between gap-3 py-2.5"><span><span class="font-medium">{{ $r['cow']->asset->name }}</span>@if ($r['dry'])<span class="block text-xs text-gray-600">{{ __('dairy_breeding.states.dry') }}</span>@endif</span><span class="shrink-0 text-right text-sm">{{ $r['on'] === null ? __('dairy_breeding.no_day') : $day($r['on']) }}@if ($r['in'] !== null)<span class="block text-xs text-gray-600">{{ $in($r['in']) }}</span>@endif</span></a></li>@endforeach</ul></section>
        @endif
        @if ($lists['served'] !== [])
            <section class="card" aria-labelledby="b-served"><h2 id="b-served" class="font-semibold">{{ __('dairy_breeding.lists.served', ['n' => $n(count($lists['served']))]) }}</h2>
                <ul class="divide-y divide-gray-100">@foreach ($lists['served'] as $r)<li><a href="{{ $go($r['cow']) }}" class="flex items-center justify-between gap-3 py-2.5"><span class="font-medium">{{ $r['cow']->asset->name }}</span><span class="shrink-0 text-right text-sm">{{ $day($r['on']) }}<span class="block text-xs text-gray-600">{{ $in(-$r['days']) }}</span></span></a></li>@endforeach</ul></section>
        @endif
        @if ($lists['rest'] !== [])
            <section class="card" aria-labelledby="b-rest"><h2 id="b-rest" class="font-semibold">{{ __('dairy_breeding.lists.rest', ['n' => $n(count($lists['rest']))]) }}</h2>
                <p class="text-xs text-gray-600">{{ __('dairy_breeding.lists.rest_help', ['days' => $n((int) \App\Modules\DairyBreeding\Support\BreedingSettings::get('rest_days'))]) }}</p>
                <ul class="divide-y divide-gray-100">@foreach ($lists['rest'] as $r)<li><a href="{{ $go($r['cow']) }}" class="flex items-center justify-between gap-3 py-2.5"><span class="font-medium">{{ $r['cow']->asset->name }}</span><span class="shrink-0 text-right text-sm">{{ __('dairy_breeding.since_calf', ['n' => $n($r['days'])]) }}</span></a></li>@endforeach</ul></section>
        @endif
        @foreach (['open', 'never'] as $list)
            @if ($lists[$list] !== [])
                <section class="card" aria-labelledby="b-{{ $list }}"><h2 id="b-{{ $list }}" class="font-semibold">{{ __('dairy_breeding.lists.'.$list, ['n' => $n(count($lists[$list]))]) }}</h2>
                    <ul class="mt-2 flex flex-wrap gap-2 text-sm">@foreach ($lists[$list] as $r)<li><a href="{{ $go($r['cow']) }}" class="inline-block rounded-full border border-gray-200 px-3 py-1.5">{{ $r['cow']->asset->name }}</a></li>@endforeach</ul></section>
            @endif
        @endforeach
    </div>
</x-layouts.panel>
