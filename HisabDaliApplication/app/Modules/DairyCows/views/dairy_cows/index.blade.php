{{-- M58.01 The cows as cards: group, milk of today and yesterday, waiting days, what comes next. Needs what CowList gives. Generated with hisab:crud, changed by hand (batch 35). --}}
@php
    use App\Modules\DairyCows\Support\CowList; use App\Modules\DairyCows\Support\Cows; use App\Modules\Livestock\Support\UnitFigures; use App\Support\Display; use Carbon\CarbonImmutable;
    $n = fn ($v) => Display::quantity($v); $day = fn (string $d) => Display::date(CarbonImmutable::parse($d));
@endphp
<x-layouts.panel :title="__('dairy_cows.title')">
    <div class="mb-3 flex flex-wrap items-start justify-between gap-3">
        <div class="min-w-0"><h1 class="text-xl font-semibold sm:text-2xl">{{ __('dairy_cows.title') }}</h1><p class="mt-1 max-w-2xl text-sm text-gray-600">{{ __('dairy_cows.intro') }}</p></div>
        @allowed('agri.livestock.unit.manage')<div class="flex flex-wrap gap-2"><a href="{{ route('panel.dairy_cows.create') }}" class="btn-primary">+ {{ __('dairy_cows.new') }}</a>@if ($all > 0)<a href="{{ route('panel.dairy_cows.calf') }}" class="btn-secondary">+ {{ __('dairy_cows.new_calf') }}</a>@endif</div>@endallowed
    </div>
    @include('dairy_cows::partials.nav', ['at' => 'cows'])

    @if ($all === 0 && ! $gone)
        <p class="card max-w-xl text-gray-600">{{ __('dairy_cows.none') }}</p>
    @else
        <form method="GET" action="{{ route('panel.dairy_cows.index') }}" class="mb-3 flex max-w-md gap-2" role="search">
            @if ($gone)<input type="hidden" name="show" value="gone">@endif @if ($group)<input type="hidden" name="group" value="{{ $group }}">@endif
            <input type="search" name="q" value="{{ $search }}" placeholder="{{ __('dairy_cows.search') }}" class="input" aria-label="{{ __('dairy_cows.search') }}"><button type="submit" class="btn-secondary">{{ __('ui.search') }}</button>
        </form>
        @if (! $gone)
            <nav class="mb-4 flex flex-wrap gap-2 text-sm" aria-label="{{ __('dairy_cows.show.group') }}">
                @foreach ([null => $all] + array_filter($counts) as $g => $count)
                    @php $on = ($g ?: null) === $group; @endphp
                    <a href="{{ route('panel.dairy_cows.index', $g ? ['group' => $g] : []) }}" @if ($on) aria-current="true" @endif @class(['rounded-lg border px-3 py-2', 'border-emerald-600 bg-emerald-50 font-medium text-emerald-800' => $on, 'border-gray-200 bg-white text-gray-600' => ! $on])>{{ $g ? __('dairy_cows.groups.'.$g) : __('dairy_cows.all') }} {{ Display::number($count) }}</a>
                @endforeach
            </nav>
        @endif
        @if ($cows->isEmpty())<p class="card max-w-xl text-gray-600">{{ $gone && $search === '' ? __('dairy_cows.none_gone') : __('dairy_cows.no_match') }}</p>
        @else
            <ul class="grid gap-3 sm:grid-cols-2 xl:grid-cols-3">
                @foreach ($cows as $cow)
                    @php $id = (string) $cow->getKey(); $g = Cows::group($cow); $m = $milk[$id]; $b = CowList::breeding($breeding[$id] ?? null); $wait = $waiting['u-'.$id]['milk'] ?? null; $soon = ($next[$id] ?? collect())->where('kind', '!=', 'breeding')->first(); @endphp
                    <li class="card !p-4">
                        <a href="{{ route('panel.dairy_cows.show', $cow) }}" class="flex items-start gap-3">
                            @if ($cow->photo_path)<img src="{{ route('panel.livestock.photo', $cow) }}" alt="{{ __('dairy_cows.photos.alt', ['name' => $cow->asset->name]) }}" loading="lazy" class="h-16 w-16 shrink-0 rounded-lg object-cover">@endif
                            <span class="min-w-0 flex-1"><span class="block text-lg font-semibold text-emerald-800">{{ $cow->asset->name }}</span>
                                <span class="block text-sm text-gray-600">{{ implode(' · ', array_filter([$cow->tag && $cow->tag !== $cow->asset->name ? $cow->tag : null, $cow->breed, UnitFigures::ageOf($cow)])) }}</span></span>
                            <span @class(['shrink-0 rounded-full px-2.5 py-1 text-xs font-medium', 'bg-emerald-100 text-emerald-900' => $g === 'milking', 'bg-gray-100 text-gray-700' => $g !== 'milking'])>{{ __('dairy_cows.groups.'.$g) }}</span>
                        </a>
                        @if ($gone)<p class="mt-2 text-sm text-gray-600">{{ $left[$id] ?? $cow->asset->status_reason }}@if ($cow->asset->status_on) · {{ Display::date($cow->asset->status_on) }}@endif</p>
                        @else
                            @if ($g === 'milking' || $m['today'] !== null || $m['yesterday'] !== null)<p class="mt-2 text-sm">{{ __('dairy_cows.card.today') }}: <strong>{{ $m['today'] === null ? '–' : __('dairy_cows.card.litre', ['n' => $n($m['today'])]) }}</strong> · {{ __('dairy_cows.card.yesterday') }}: {{ $m['yesterday'] === null ? '–' : __('dairy_cows.card.litre', ['n' => $n($m['yesterday'])]) }}</p>@endif
                            @if ($wait)<p class="mt-1 text-sm font-medium text-red-700">{{ __('dairy_cows.card.wait', ['day' => $day($wait['until'])]) }}</p>@endif
                            @if ($b)<p class="mt-1 text-sm text-gray-700">{{ $b }}</p>@endif
                            @if ($soon)<p @class(['mt-1 text-sm', 'text-amber-800' => $soon->next_on->toDateString() <= $today, 'text-gray-600' => $soon->next_on->toDateString() > $today])>{{ Display::date($soon->next_on) }}: {{ __('livestock.care.'.$soon->kind, ['name' => $soon->detail('name', '')]) }}</p>@endif
                            @if ($t = $tasks[$id] ?? null)<p @class(['mt-1 text-sm', 'text-amber-800' => $t->due_on->toDateString() <= $today, 'text-gray-600' => $t->due_on->toDateString() > $today])>{{ Display::date($t->due_on) }}: {{ $t->name }}</p>@endif
                        @endif
                    </li>
                @endforeach
            </ul>
            <div class="mt-4">{{ $cows->links() }}</div>
        @endif
    @endif
    <p class="mt-5 flex flex-wrap gap-x-5 gap-y-1 text-sm">
        @if ($gone)<a class="btn-link !px-0" href="{{ route('panel.dairy_cows.index') }}">← {{ __('dairy_cows.nav.here') }}</a>
        @else
            @if ($all > 0)<a class="btn-link !px-0" href="{{ route('panel.dairy_cows.print', array_filter(['group' => $group])) }}">{{ __('dairy_cows.paper.print') }}</a>@if (\App\Support\Access\Access::allows('core.report.report.export'))<a class="btn-link !px-0" href="{{ route('panel.dairy_cows.export', array_filter(['group' => $group])) }}">{{ __('dairy_cows.paper.excel') }}</a>@endif @endif
            <a class="btn-link !px-0" href="{{ route('panel.dairy_cows.index', ['show' => 'gone']) }}">{{ __('dairy_cows.nav.gone') }}</a>
            @allowed('agri.livestock.unit.manage')<a class="btn-link !px-0" href="{{ route('panel.dairy_cows.settings') }}">{{ __('dairy_cows.nav.settings') }}</a>@endallowed
        @endif
    </p>
</x-layouts.panel>
