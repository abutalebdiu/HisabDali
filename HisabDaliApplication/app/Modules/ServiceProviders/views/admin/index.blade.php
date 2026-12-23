{{-- M81.02 Providers of services (/admin/service_providers). Needs $providers, $tab, $tabs, $counts, $search, $verified (by business). Added by hand (batch 22). --}}
@php use App\Support\Display; $t = fn (string $key) => __('service_providers.admin.'.$key); @endphp
<x-layouts.admin :title="$t('title')">
    <h1 class="text-xl font-semibold">{{ $t('title') }}</h1>
    <p class="mt-1 max-w-3xl text-sm text-gray-600">{{ $t('intro') }}</p>
    <p class="mt-2 mb-4 max-w-3xl rounded-lg bg-amber-50 px-4 py-3 text-sm text-amber-900">{{ $t('not_checked') }}</p>
    @include('sellers::partials.status_tabs', ['route' => 'admin.service_providers.index', 'statuses' => $tabs, 'status' => $tab, 'counts' => $counts, 'keep' => ['q' => $search]])
    <form method="GET" action="{{ route('admin.service_providers.index') }}" class="mb-4 flex flex-wrap gap-2" role="search">
        <input type="hidden" name="status" value="{{ $tab }}">
        <input type="search" name="q" value="{{ $search }}" placeholder="{{ $t('search') }}" class="input max-w-sm" aria-label="{{ __('ui.search') }}">
        <button type="submit" class="btn-secondary">{{ __('ui.search') }}</button>
        @if ($search !== '')<a href="{{ route('admin.service_providers.index', ['status' => $tab]) }}" class="btn-link">{{ __('ui.clear') }}</a>@endif
    </form>
    @if ($providers->isEmpty())
        <p class="card text-gray-600">{{ $search === '' ? $t('empty') : __('ui.no_match') }}</p>
    @else
        <div class="card overflow-x-auto p-0">
            <table class="table">
                <thead><tr><th>{{ $t('columns.provider') }}</th><th>{{ $t('columns.place') }}</th><th class="text-right">{{ $t('columns.services') }}</th><th>{{ $t('columns.sent') }}</th></tr></thead>
                <tbody>
                    @foreach ($providers as $provider)
                        <tr>
                            <td>
                                <a href="{{ route('admin.service_providers.show', $provider) }}" class="text-indigo-700 hover:underline">{{ $provider->name }}</a>
                                @isset ($verified[(string) $provider->business_id]) @include('identity_checks::partials.mark') @endisset
                                @if ($provider->old_name)<span class="rounded bg-amber-50 px-1.5 py-0.5 text-xs text-amber-900">{{ $t('renamed') }}</span>@endif
                                <span class="block text-xs text-gray-500"><span class="font-mono">{{ $provider->number }}</span> · {{ __('service_providers.kinds.'.$provider->kind) }} · {{ $provider->business?->name }}@if ($provider->business?->status !== 'active') ({{ $t('business_states.'.$provider->business?->status) }})@endif</span>
                            </td>
                            <td>{{ $provider->placeLabel() }}</td>
                            <td class="text-right">{{ Display::number($provider->offers_count) }}</td>
                            <td class="whitespace-nowrap">{{ $provider->applied_at ? Display::date($provider->applied_at->copy()->timezone('Asia/Dhaka')) : '-' }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        <div class="mt-4">{{ $providers->links() }}</div>
    @endif
</x-layouts.admin>
