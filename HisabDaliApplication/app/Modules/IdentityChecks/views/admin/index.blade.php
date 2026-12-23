{{-- M80.13 Identity checks (/admin/identity_checks), who waits longest first. Needs $checks, $tab, $counts, $search. Added by hand (batch 22). --}}
@php
    use App\Modules\IdentityChecks\Support\IdentitySettings; use App\Support\Audit\Mask; use App\Support\Display;
    $time = fn ($at) => $at ? Display::digits($at->copy()->timezone('Asia/Dhaka')->format('d-m-Y H:i')) : '-';
    $due = now()->subHours((int) IdentitySettings::get('answer_hours'));
@endphp
<x-layouts.admin :title="__('identity_checks.title')">
    <div class="flex flex-wrap items-center justify-between gap-2">
        <h1 class="text-xl font-semibold">{{ __('identity_checks.title') }}</h1>
        <a href="{{ route('admin.identity_checks.settings') }}" class="btn-secondary">{{ __('identity_checks.admin.settings') }}</a>
    </div>
    <p class="mt-1 mb-4 max-w-3xl text-sm text-gray-600">{{ __('identity_checks.admin.intro') }}</p>
    @unless (IdentitySettings::get('open'))<p class="mb-4 rounded-lg bg-amber-50 px-4 py-3 text-sm text-amber-900">{{ __('identity_checks.admin.off') }}</p>@endunless
    @include('sellers::partials.status_tabs', ['route' => 'admin.identity_checks.index', 'statuses' => __('identity_checks.states') + __('identity_checks.admin.tabs'), 'status' => $tab, 'counts' => $counts, 'keep' => ['q' => $search]])
    <form method="GET" action="{{ route('admin.identity_checks.index') }}" class="mb-4 flex flex-wrap gap-2" role="search">
        <input type="hidden" name="status" value="{{ $tab }}">
        <input type="search" name="q" value="{{ $search }}" placeholder="{{ __('identity_checks.admin.search') }}" class="input max-w-sm" aria-label="{{ __('ui.search') }}">
        <button type="submit" class="btn-secondary">{{ __('ui.search') }}</button>
        @if ($search !== '')<a href="{{ route('admin.identity_checks.index', ['status' => $tab]) }}" class="btn-link">{{ __('ui.clear') }}</a>@endif
    </form>
    @if ($checks->isEmpty())
        <p class="card text-gray-600">{{ $search === '' ? __('identity_checks.admin.empty') : __('ui.no_match') }}</p>
    @else
        <div class="card overflow-x-auto p-0">
            <table class="table">
                <thead><tr><th>{{ __('identity_checks.admin.columns.who') }}</th><th>{{ __('identity_checks.admin.columns.nid') }}</th><th>{{ __('identity_checks.admin.columns.sent') }}</th><th>{{ __('identity_checks.admin.columns.state') }}</th></tr></thead>
                <tbody>
                    @foreach ($checks as $check)
                        <tr>
                            <td><a href="{{ route('admin.identity_checks.show', $check) }}" class="text-indigo-700 hover:underline">{{ $check->user?->name }}</a><span class="block text-xs text-gray-500"><span class="font-mono">{{ $check->number }}</span> · {{ Display::digits((string) Mask::mobile((string) $check->user?->mobile)) }}</span></td>
                            <td class="whitespace-nowrap">{{ $check->nid_last4 ? Display::digits((string) $check->maskedSensitive('nid')) : '-' }}</td>
                            <td class="whitespace-nowrap">{{ $time($check->sent_at) }}@if ($check->isWaiting() && $check->sent_at->lt($due))<span class="block text-xs text-rose-700">{{ __('identity_checks.admin.late') }}</span>@endif</td>
                            <td>{{ $check->stateLabel() }}@if ($check->reason)<span class="block text-xs text-gray-500">{{ $check->reasonLabel() }}</span>@endif</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        <div class="mt-4">{{ $checks->links() }}</div>
    @endif
</x-layouts.admin>
