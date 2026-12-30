{{-- M82.01 Prices of a whole section on one page. Needs $sections, $at, $sizes. Added by hand (batch 46). --}}
@php use App\Modules\RestMenu\Support\Menu; use App\Support\Display; @endphp
<x-layouts.panel :title="__('rest_menu.prices.title')">
    <h1 class="mb-3 text-xl font-semibold">{{ __('rest_menu.prices.title') }}</h1>
    @include('rest_menu::partials.nav', ['at' => 'prices'])
    @if ($sections->count() > 1)<p class="mb-3 flex flex-wrap gap-2 text-sm">@foreach ($sections as $s)<a href="{{ route('panel.rest_menu.prices', ['section' => $s->getKey()]) }}" @if ($s->is($at)) aria-current="page" @endif @class(['rounded-lg border px-3 py-2', 'border-emerald-600 bg-emerald-50 font-medium' => $s->is($at), 'border-gray-200 bg-white' => ! $s->is($at)])>{{ $s->name }}</a>@endforeach</p>@endif
    @if ($sizes->isEmpty())<p class="card max-w-xl text-gray-600">{{ __('rest_menu.none') }}</p>
    @else
        <form method="POST" action="{{ route('panel.rest_menu.prices.save') }}" class="card max-w-3xl" novalidate>
            @csrf
            @method('PUT')
            <ul class="divide-y divide-gray-100">@foreach ($sizes as $s)<li class="flex items-center justify-between gap-3 py-2"><label for="p_{{ $s->getKey() }}" class="min-w-0">{{ Menu::name($s) }}</label><div class="w-32 shrink-0"><x-form.number :name="'prices['.$s->getKey().']'" :id="'p_'.$s->getKey()" :decimals="2" :value="$s->item->sell_price === null ? null : Display::quantity($s->item->sell_price)" /></div></li>@endforeach</ul>
            <div class="mt-3 flex gap-2"><button type="submit" class="btn-primary">{{ __('ui.save') }}</button><a href="{{ route('panel.rest_menu.index') }}" class="btn-secondary">{{ __('ui.cancel') }}</a></div>
            <p class="help">{{ __('rest_menu.prices.help') }}</p>
        </form>
    @endif
</x-layouts.panel>
