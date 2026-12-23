{{-- M35.02 QR codes of every business (/admin/qr_codes). Needs $codes, $labels, $sums, $tab, $search, $counts. Added by hand (batch 18). --}}
@php use App\Support\Display; @endphp
<x-layouts.admin :title="__('qr_codes.title')">
    <div class="flex flex-wrap items-center justify-between gap-2">
        <h1 class="text-xl font-semibold">{{ __('qr_codes.title') }}</h1>
        <span class="flex flex-wrap gap-2"><a href="{{ route('admin.qr_messages.index') }}" class="btn-secondary">{{ __('qr_messages.admin.title') }}</a>
        <a href="{{ route('admin.qr_codes.settings') }}" class="btn-secondary">{{ __('qr_codes.settings.title') }}</a></span>
    </div>
    <p class="mt-1 mb-4 max-w-3xl text-sm text-gray-600">{{ __('qr_codes.admin.intro') }}</p>
    @include('sellers::partials.status_tabs', ['route' => 'admin.qr_codes.index', 'statuses' => __('qr_codes.admin.tabs'), 'status' => $tab, 'counts' => $counts, 'keep' => ['q' => $search]])
    <form method="GET" action="{{ route('admin.qr_codes.index') }}" class="mb-4 flex flex-wrap gap-2" role="search">
        <input type="hidden" name="status" value="{{ $tab }}">
        <input type="search" name="q" value="{{ $search }}" placeholder="{{ __('qr_codes.admin.search') }}" class="input max-w-md" aria-label="{{ __('ui.search') }}">
        <button type="submit" class="btn-secondary">{{ __('ui.search') }}</button>
        @if ($search !== '')<a href="{{ route('admin.qr_codes.index', ['status' => $tab]) }}" class="btn-link">{{ __('ui.clear') }}</a>@endif
    </form>
    @if ($codes->isEmpty())
        <p class="card text-gray-600">{{ $search === '' ? __('qr_codes.admin.empty') : __('ui.no_match') }}</p>
    @else
        <div class="card overflow-x-auto p-0">
            <table class="table">
                <thead><tr><th>{{ __('qr_codes.fields.number') }}</th><th>{{ __('qr_codes.fields.name') }}</th><th>{{ __('qr_codes.fields.business') }}</th><th>{{ __('qr_codes.fields.state') }}</th><th class="text-right">{{ __('qr_codes.figures.all') }}</th></tr></thead>
                <tbody>
                    @foreach ($codes as $code)
                        <tr>
                            <td class="whitespace-nowrap font-mono"><a href="{{ route('admin.qr_codes.show', $code->id) }}" class="text-indigo-700 hover:underline">{{ $code->numberText() }}</a></td>
                            <td>{{ $labels[(string) $code->id]['name'] }}<span class="block text-xs text-gray-500">{{ __('qr_codes.kinds.'.$code->kind) }}</span></td>
                            <td>{{ $code->business?->name }}</td>
                            <td @class(['text-rose-700' => $code->isStopped()])>{{ $code->stateLabel() }}</td>
                            <td class="text-right">{{ Display::number($sums[(string) $code->id]['all']) }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        <div class="mt-4">{{ $codes->links() }}</div>
    @endif
</x-layouts.admin>
