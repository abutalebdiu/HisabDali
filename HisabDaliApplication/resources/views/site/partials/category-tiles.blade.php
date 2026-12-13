@php use App\Support\Display; use App\Support\Site\SampleCatalog as C; @endphp
{{-- Category tiles from the one market list: icon, name, count. $route is the category route name, $counts slug => count. --}}
<div class="grid grid-cols-2 gap-3 sm:grid-cols-3 lg:grid-cols-4">
    @foreach ($list as $c)
        <a href="{{ route($route, $c['slug']) }}" class="flex items-center gap-3 rounded-2xl border border-gray-200 bg-white p-3 shadow-sm hover:border-emerald-300 hover:shadow-md">
            <span class="grid h-11 w-11 shrink-0 place-items-center rounded-xl bg-emerald-50 text-2xl" aria-hidden="true">{{ $c['icon'] }}</span>
            <span class="min-w-0 flex-1">
                <span class="block truncate text-sm font-medium text-gray-900">{{ C::t($c) }}</span>
                <span class="block text-xs text-gray-500">{{ __($countKey, ['count' => Display::number($counts[$c['slug']] ?? 0)]) }}</span>
            </span>
        </a>
    @endforeach
</div>
