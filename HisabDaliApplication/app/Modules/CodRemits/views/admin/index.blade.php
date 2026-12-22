{{-- M18.07 Which carriers have sellers' money too long, or gave less (/admin/cod_remits). Needs $rows, $tab, $search, $counts, $sums. Added by hand (batch 16). --}}
@php use App\Modules\Ledger\Support\Money; use App\Support\Audit\Mask; use App\Support\Display; @endphp
<x-layouts.admin :title="__('cod_remit.admin.title')">
    <div class="flex flex-wrap items-center justify-between gap-2">
        <h1 class="text-xl font-semibold">{{ __('cod_remit.admin.title') }}</h1>
        <a href="{{ route('admin.cod_remits.settings') }}" class="btn-secondary">{{ __('cod_remit.settings.title') }}</a>
    </div>
    <p class="mt-1 mb-4 max-w-3xl text-sm text-gray-600">{{ __('cod_remit.admin.intro') }}</p>
    <dl class="mb-4 grid gap-3 sm:grid-cols-3">
        @foreach (['all', 'late', 'short'] as $key)<div class="card"><dt class="text-xs text-gray-500">{{ __('cod_remit.admin.sums.'.$key) }}</dt><dd class="mt-1 text-lg font-semibold">{{ Money::show($sums[$key]) }}</dd></div>@endforeach
    </dl>
    @include('sellers::partials.status_tabs', ['route' => 'admin.cod_remits.index', 'statuses' => __('cod_remit.admin.tabs'), 'status' => $tab, 'counts' => $counts, 'keep' => ['q' => $search]])
    <form method="GET" action="{{ route('admin.cod_remits.index') }}" class="mb-4 flex flex-wrap gap-2" role="search">
        <input type="hidden" name="status" value="{{ $tab }}">
        <input type="search" name="q" value="{{ $search }}" placeholder="{{ __('cod_remit.admin.search') }}" class="input max-w-sm" aria-label="{{ __('ui.search') }}">
        <button type="submit" class="btn-secondary">{{ __('ui.search') }}</button>
    </form>
    @if ($rows->isEmpty())
        <p class="card text-gray-600">{{ $search === '' ? __('cod_remit.admin.empty') : __('ui.no_match') }}</p>
    @else
        <div class="card overflow-x-auto p-0">
            <table class="table">
                <thead><tr><th>{{ __('cod_remit.who') }}</th><th>{{ __('cod_remit.admin.seller') }}</th><th class="text-right">{{ __('cod_remit.admin.has') }}</th><th class="text-right">{{ __('cod_remit.admin.days') }}</th><th class="text-right">{{ __('cod_remit.late') }}</th><th class="text-right">{{ __('cod_remit.sums.short') }}</th></tr></thead>
                <tbody>
                    @foreach ($rows as $row)
                        <tr>
                            <td>{{ $row->name ?: __('cod_remit.kinds.'.$row->kind) }}<span class="block text-xs text-gray-500">{{ __('cod_remit.kinds.'.$row->kind) }}@if ($row->mobile) · {{ Display::digits(Mask::mobile($row->mobile)) }}@endif</span></td>
                            <td>{{ $row->seller }}</td>
                            <td class="whitespace-nowrap text-right">{{ Money::show($row->paisa) }}<span class="block text-xs text-gray-500">{{ __('cod_remit.orders', ['count' => Display::number($row->n)]) }}</span></td>
                            <td class="text-right">{{ Display::number($row->days) }}</td>
                            <td @class(['whitespace-nowrap text-right', 'text-rose-700' => $row->late_n > 0])>{{ $row->late_n > 0 ? Money::show($row->late_paisa) : '—' }}</td>
                            <td class="whitespace-nowrap text-right">{{ $row->short_n > 0 ? Money::show($row->short_paisa) : '—' }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        <div class="mt-4">{{ $rows->links() }}</div>
    @endif
</x-layouts.admin>
