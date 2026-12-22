{{-- M21.03 Products in front (/admin/featured): what waits, runs and ended. Added by hand (batch 18). --}}
@php use App\Modules\Ledger\Support\Money; use App\Support\Display; @endphp
<x-layouts.admin :title="__('featured.admin.title')">
    @include('featured::admin.nav', ['active' => 'list'])
    <h1 class="text-xl font-semibold">{{ __('featured.admin.title') }}</h1>
    <p class="mt-1 mb-2 max-w-3xl text-sm text-gray-600">{{ __('featured.admin.intro') }}</p>
    @unless ($settings['on'])<p class="mb-4 rounded-lg bg-amber-50 px-4 py-3 text-sm text-amber-900">{{ __('featured.admin.off') }}</p>@endunless

    <nav class="mb-4 flex flex-wrap gap-2" aria-label="{{ __('featured.admin.title') }}">
        @foreach ($counts as $key => $n)
            <a href="{{ route('admin.featured.index', array_filter(['show' => $key, 'q' => $search])) }}" @if ($tab === $key) aria-current="page" @endif
               @class(['rounded-full px-3 py-1.5 text-sm ring-1 ring-inset', 'bg-indigo-600 text-white ring-indigo-600' => $tab === $key, 'bg-white text-gray-700 ring-gray-300 hover:bg-gray-50' => $tab !== $key])>{{ __('featured.stages.'.$key) }} ({{ Display::number($n) }})</a>
        @endforeach
    </nav>
    <form method="GET" action="{{ route('admin.featured.index') }}" class="mb-4 flex gap-2" role="search">
        <input type="hidden" name="show" value="{{ $tab }}">
        <input type="search" name="q" value="{{ $search }}" placeholder="{{ __('ui.search_placeholder') }}" class="input max-w-sm" aria-label="{{ __('ui.search') }}">
        <button type="submit" class="btn-secondary">{{ __('ui.search') }}</button>
    </form>

    @if ($rows->isEmpty())
        <p class="card text-gray-600">{{ __('featured.admin.empty') }}</p>
    @else
        <div class="card overflow-x-auto p-0">
            <table class="table">
                <thead><tr><th>{{ __('featured.admin.seller') }}</th><th>{{ __('featured.fields.listing') }}</th><th>{{ __('featured.fields.place') }}</th><th>{{ __('featured.admin.when') }}</th><th class="text-right">{{ __('featured.fee') }}</th><th></th></tr></thead>
                <tbody>
                    @foreach ($rows as $row)
                        <tr>
                            <td>{{ $row->business?->name }}</td>
                            <td>{{ $row->listing?->title() }}@if ($row->txn_id)<span class="block font-mono text-xs text-gray-600">{{ $row->txn_id }}</span>@endif</td>
                            <td>{{ $row->placeLabel() }}@if ($row->hold_reason && $tab === 'running')<span class="block text-xs text-rose-700">{{ __('featured.held') }}</span>@endif</td>
                            <td class="whitespace-nowrap">{{ Display::date($row->from_on) }}<span class="block text-xs text-gray-600">{{ __('featured.panel.until', ['date' => Display::date($row->to_on)]) }}</span></td>
                            <td class="whitespace-nowrap text-right">{{ $row->is_free ? __('featured.free') : Money::show($row->fee_paisa) }}</td>
                            <td class="text-right"><a href="{{ route('admin.featured.show', $row) }}" class="btn-link">{{ __('ui.view') }}</a></td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        <div class="mt-4">{{ $rows->links() }}</div>
    @endif
</x-layouts.admin>
