{{-- M81.16 Offices and institutions (/admin/service_offices). Needs $offices, $tab, $tabs, $counts, $search. Added by hand (batch 48). --}}
@php use App\Support\Display; $t = fn (string $key) => __('service_offices.admin.'.$key); @endphp
<x-layouts.admin :title="$t('title')">
    <h1 class="text-xl font-semibold">{{ $t('title') }}</h1>
    <p class="mb-4 mt-1 max-w-3xl text-sm text-gray-600">{{ $t('intro') }}</p>
    @include('sellers::partials.status_tabs', ['route' => 'admin.service_offices.index', 'statuses' => $tabs, 'status' => $tab, 'counts' => $counts, 'keep' => ['q' => $search]])
    <form method="GET" action="{{ route('admin.service_offices.index') }}" class="mb-4 flex flex-wrap gap-2" role="search">
        <input type="hidden" name="status" value="{{ $tab }}">
        <input type="search" name="q" value="{{ $search }}" placeholder="{{ $t('search') }}" class="input max-w-sm" aria-label="{{ __('ui.search') }}">
        <button type="submit" class="btn-secondary">{{ __('ui.search') }}</button>
    </form>
    @if ($offices->isEmpty())
        <p class="card text-gray-600">{{ $search === '' ? $t('empty') : __('ui.no_match') }}</p>
    @else
        <div class="card overflow-x-auto p-0">
            <table class="table">
                <thead><tr><th>{{ $t('columns.office') }}</th><th class="text-right">{{ $t('columns.places') }}</th><th class="text-right">{{ $t('columns.people') }}</th><th>{{ $t('columns.sent') }}</th></tr></thead>
                <tbody>
                    @foreach ($offices as $office)
                        <tr><td><a href="{{ route('admin.service_offices.show', $office) }}" class="text-indigo-700 hover:underline">{{ $office->name }}</a><span class="block text-xs text-gray-500">{{ __('service_offices.kinds.'.$office->kind) }}</span></td><td class="text-right">{{ Display::number($office->places_count) }}</td><td class="text-right">{{ Display::number($office->people_count) }}</td><td class="whitespace-nowrap">{{ $office->paper_sent_at ? Display::date($office->paper_sent_at->copy()->timezone('Asia/Dhaka')) : '-' }}</td></tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        <div class="mt-4">{{ $offices->links() }}</div>
    @endif
</x-layouts.admin>
