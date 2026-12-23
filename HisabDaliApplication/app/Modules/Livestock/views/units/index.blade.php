{{-- M30.02 Animals, groups and ponds (/panel/livestock): cards, so it reads on a phone. Needs $units, $gone, $counts, $batches, $heads, $batchHeads, $figures, $waiting, $next, $today. Added by hand (batch 25). --}}
@php use App\Support\Display; @endphp
<x-layouts.panel :title="__('livestock.title')">
    <div class="mb-3 flex flex-wrap items-start justify-between gap-3">
        <div class="min-w-0"><h1 class="text-xl font-semibold sm:text-2xl">{{ __('livestock.title') }}</h1><p class="mt-1 max-w-2xl text-sm text-gray-600">{{ __('livestock.intro') }}</p></div>
        <div class="flex flex-wrap gap-2">
            @if ($counts->here > 0)@allowed('agri.livestock.record.create')<a href="{{ route('panel.livestock.daily.create') }}" class="btn-primary">{{ __('livestock.daily') }}</a>@endallowed @endif
            @allowed('agri.livestock.unit.manage')<a href="{{ route('panel.livestock.create') }}" class="{{ $counts->here > 0 ? 'btn-secondary' : 'btn-primary' }}">+ {{ __('livestock.new') }}</a>@endallowed
        </div>
    </div>
    @include('livestock::partials.nav', ['at' => $gone ? 'gone' : 'now'])
    @if ($gone)<h2 class="mb-2 font-semibold">{{ __('livestock.gone_title') }}</h2>@endif

    @if ($units->isEmpty())
        <p class="card text-gray-600">{{ $gone ? __('ui.no_match') : __('livestock.none') }}</p>
    @else
        <ul class="grid gap-3 sm:grid-cols-2 xl:grid-cols-3">
            @foreach ($units as $unit)
                @php
                    $id = (string) $unit->getKey(); $mine = $batches[$id] ?? collect(); $f = $figures['u-'.$id] ?? null; $alive = ($heads[$id] ?? null)?->alive ?? 0; $soon = $next[$id] ?? collect();
                @endphp
                <li class="card !p-4">
                    <div class="flex items-start gap-3">
                        @if ($unit->photo_path)<img src="{{ route('panel.livestock.photo', $unit) }}" alt="{{ __('livestock.photo_alt', ['name' => $unit->asset->name]) }}" loading="lazy" class="h-14 w-14 shrink-0 rounded-lg object-cover">@endif
                        <div class="min-w-0 flex-1">
                            <a href="{{ route('panel.livestock.show', $unit) }}" class="font-semibold text-emerald-800 hover:underline">{{ $unit->asset->name }}</a>
                            <p class="text-xs text-gray-600">{{ implode(' · ', array_filter([$unit->isPond() ? __('livestock.forms.pond') : $unit->kindName(), $unit->asset->code, $unit->tag && $unit->tag !== $unit->asset->name ? $unit->tag : null, \App\Modules\Livestock\Support\UnitFigures::ageOf($unit)])) }}</p>
                        </div>
                        @if (! $unit->isAnimal() && ! $gone)<span class="shrink-0 text-right text-lg font-semibold">{{ $unit->isPond() && $alive > 0 ? __('livestock.now.about', ['n' => Display::number($alive)]) : __('livestock.now.heads', ['n' => Display::number($alive)]) }}</span>@endif
                    </div>
                    @if ($gone)
                        <p class="mt-2 text-sm text-gray-600">{{ $unit->asset->status_reason }}@if ($unit->asset->status_on) · {{ Display::date($unit->asset->status_on) }}@endif</p>
                    @else
                        @if ($f && ($f['milk'] > 0 || $f['weight'] !== null))<p class="mt-2 text-sm text-gray-700">{{ implode(' · ', array_filter([$f['milk'] > 0 ? __('livestock.now.milk_week').' '.__('livestock.now.litre', ['n' => Display::quantity($f['milk'])]) : null, $f['weight'] !== null ? __('livestock.now.weight').' '.__('livestock.now.kg', ['n' => Display::quantity($f['weight'])]) : null])) }}</p>@endif
                        @foreach ($mine as $b)
                            @php $bk = 'b-'.$b->getKey(); $bf = $figures[$bk] ?? null; @endphp
                            <a href="{{ route('panel.livestock.batches.show', $b) }}" class="mt-2 flex items-center justify-between gap-2 rounded-lg bg-gray-50 px-3 py-2 text-sm hover:bg-emerald-50"><span class="min-w-0"><span class="font-medium">{{ $b->operation->title }}</span><span class="block text-xs text-gray-600">{{ __('livestock.now.day', ['n' => Display::number(1 + (int) $b->operation->starts_on->startOfDay()->diffInDays(\Carbon\CarbonImmutable::parse($today)))]) }}@if ($bf && $bf['eggs'] > 0) · {{ __('livestock.now.eggs_week') }} {{ __('livestock.now.heads', ['n' => Display::number($bf['eggs'])]) }}@endif</span></span><span class="shrink-0">{{ __($unit->isPond() ? 'livestock.now.about' : 'livestock.now.heads', ['n' => Display::number(($batchHeads[(string) $b->getKey()] ?? null)?->alive ?? 0)]) }}</span></a>
                        @endforeach
                        @if (! $unit->isAnimal() && $mine->isEmpty())<p class="mt-2 text-sm text-gray-600">{{ __($unit->isPond() ? 'livestock.now.no_cycle' : 'livestock.now.no_batch') }}</p>@endif
                        @include('livestock::partials.waiting', ['waiting' => $waiting['u-'.$id] ?? [], 'short' => true])
                        @foreach ($soon->take(2) as $n)<p @class(['mt-1 text-xs', 'text-amber-800' => $n->next_on->toDateString() <= $today, 'text-gray-600' => $n->next_on->toDateString() > $today])>{{ Display::date($n->next_on) }}: {{ __('livestock.care.'.$n->kind, ['name' => $n->detail('name', '')]) }}</p>@endforeach
                    @endif
                </li>
            @endforeach
        </ul>
        <div class="mt-4">{{ $units->links() }}</div>
    @endif
    @if ($gone)<p class="mt-4"><a href="{{ route('panel.livestock.index') }}" class="btn-link !px-0">← {{ __('livestock.now_list') }}</a></p>
    @elseif ($counts->gone > 0)<p class="mt-4"><a href="{{ route('panel.livestock.index', ['show' => 'gone']) }}" class="btn-link !px-0">{{ __('livestock.gone_list', ['n' => Display::number($counts->gone)]) }}</a></p>@endif
</x-layouts.panel>
