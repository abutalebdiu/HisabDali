{{-- M82.03 Cooked dishes with their recipe, cost and what is left. Needs $rows (dish, sizes, anchor, recipe, f, one), $sort, $mayManage. Added by hand (batch 46). --}}
@php use App\Modules\Ledger\Support\Money; use App\Support\Display; @endphp
<x-layouts.panel :title="__('rest_recipes.title')">
    <h1 class="mb-1 text-xl font-semibold sm:text-2xl">{{ __('rest_recipes.title') }}</h1>
    <p class="mb-3 max-w-3xl text-sm text-gray-600">{{ __('rest_recipes.intro') }} {{ __('rest_recipes.secret') }}</p>
    @include('rest_menu::partials.nav', ['at' => 'recipes'])
    @if ($rows->isEmpty())<p class="card max-w-xl text-gray-600">{{ __('rest_recipes.no_dishes') }} <a class="btn-link !px-0" href="{{ route('panel.rest_menu.index') }}">{{ __('rest_menu.title') }}</a></p>
    @else
        <p class="mb-3 flex flex-wrap items-center gap-2 text-sm"><span class="text-gray-600">{{ __('rest_recipes.sort.label') }}</span>@foreach (['menu', 'cost', 'left'] as $k)<a href="{{ route('panel.rest_recipes.index', $k === 'menu' ? [] : ['sort' => $k]) }}" @if ($sort === $k) aria-current="page" @endif @class(['rounded-lg border px-3 py-2', 'border-emerald-600 bg-emerald-50 font-medium' => $sort === $k, 'border-gray-200 bg-white' => $sort !== $k])>{{ __('rest_recipes.sort.'.$k) }}</a>@endforeach</p>
        <ul class="card max-w-3xl divide-y divide-gray-100 !p-0">
            @foreach ($rows as $r)
                <li class="flex items-start justify-between gap-3 px-4 py-3">
                    <span class="min-w-0"><a class="font-medium text-emerald-800 hover:underline" href="{{ route('panel.rest_recipes.show', $r['dish']) }}">{{ $r['dish']->title() }}</a>
                        <span class="block text-sm text-gray-600">@if ($r['f'] === null){{ __('rest_recipes.none_yet') }}@elseif ($r['f']['broken'])<span class="text-red-700">{{ __('rest_recipes.broken') }}</span>@else{{ $r['f']['most'] > 0 ? __('rest_recipes.enough', ['n' => Display::number($r['f']['most'])]) : __('rest_recipes.enough_none', ['name' => $r['f']['first']?->name]) }}@endif</span></span>
                    @if ($r['f'] === null)@if ($mayManage)<a class="btn-secondary shrink-0" href="{{ route('panel.rest_recipes.edit', $r['dish']) }}">{{ __('rest_recipes.write') }}</a>@endif
                    @elseif (($r['one']['cost'] ?? null) !== null)<span class="shrink-0 text-right text-sm"><span class="font-semibold">{{ __('rest_recipes.cost', ['sum' => Money::show($r['one']['cost'])]) }}</span>@if ($r['one']['left'] !== null)<span @class(['block', 'text-gray-600' => $r['one']['left'] >= 0, 'text-red-700' => $r['one']['left'] < 0])>{{ __('rest_recipes.left', ['sum' => Money::signed($r['one']['left']), 'percent' => Display::digits($r['one']['percent'])]) }}</span>@endif</span>@endif
                </li>
            @endforeach
        </ul>
        <p class="help max-w-3xl">{{ __('rest_recipes.cost_help') }}</p>
    @endif
</x-layouts.panel>
