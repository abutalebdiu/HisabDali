{{-- M18.05, M18.09 What every seller owes (admin). Added by hand (batch 14). --}}
@php
    use App\Modules\Commission\Controllers\AdminDuesController;
    use App\Modules\Ledger\Support\Money;
    use App\Support\Display;
@endphp
<x-layouts.admin :title="__('seller_dues.title')">
    @include('commission::partials.nav', ['active' => 'dues'])
    <h1 class="text-xl sm:text-2xl font-semibold mb-1">{{ __('seller_dues.title') }}</h1>
    <p class="text-sm text-gray-600 mb-4">{{ __('seller_dues.intro') }}</p>

    <div class="card mb-4 flex flex-wrap items-center justify-between gap-3">
        <p><span class="text-sm text-gray-500">{{ __('seller_dues.total') }}</span> <span class="text-lg font-bold">{{ Money::show($total) }}</span></p>
        @if ($waiting > 0)
            <a href="{{ route('admin.seller_payments.index') }}" class="btn-link !text-indigo-700">{{ __('seller_dues.waiting', ['count' => Display::number($waiting)]) }}</a>
        @endif
    </div>

    <div class="flex flex-wrap items-center gap-2 mb-4 text-sm">
        @foreach (AdminDuesController::TABS as $key)
            <a href="{{ route('admin.seller_dues.index', array_filter(['show' => $key, 'q' => $search])) }}"
               @class(['whitespace-nowrap rounded-full px-3 py-1 ring-1 ring-inset', 'bg-indigo-600 text-white ring-indigo-600' => $tab === $key, 'bg-white text-gray-700 ring-gray-200 hover:bg-gray-50' => $tab !== $key])>{{ __('seller_dues.tabs.'.$key) }} {{ Display::number($counts[$key]) }}</a>
        @endforeach
        <form method="GET" action="{{ route('admin.seller_dues.index') }}" class="flex gap-2 w-full sm:w-auto sm:ml-auto" role="search">
            <input type="search" name="q" value="{{ $search }}" placeholder="{{ __('seller_dues.search_placeholder') }}" class="input sm:w-64" aria-label="{{ __('ui.search') }}">
            <button type="submit" class="btn-secondary">{{ __('ui.search') }}</button>
        </form>
    </div>

    @if ($accounts->isEmpty())
        <p class="card text-gray-600">{{ $search === '' ? __('seller_dues.empty') : __('ui.no_match') }}</p>
    @else
        <div class="card overflow-x-auto p-0">
            <table class="table">
                <thead>
                    <tr>
                        <th>{{ __('seller_dues.seller') }}</th>
                        <th class="text-right">{{ __('seller_dues.balance') }}</th>
                        <th class="text-right">{{ __('seller_dues.limit_head') }}</th>
                        <th>{{ __('seller_dues.state_head') }}</th>
                        <th class="text-right"><span class="sr-only">{{ __('ui.actions') }}</span></th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($accounts as $account)
                        <tr>
                            <td>{{ $account->business?->name }}<span class="block font-mono text-xs text-gray-500">{{ implode(' · ', array_filter([$account->profile?->application_no, $account->provider?->number])) }}</span></td>
                            <td class="text-right whitespace-nowrap font-medium">{{ $account->balance_paisa < 0 ? '− ' : '' }}{{ Money::show(abs($account->balance_paisa)) }}</td>
                            <td class="text-right whitespace-nowrap">{{ $account->limit() > 0 ? Money::show($account->limit()) : __('seller_dues.no_limit') }}</td>
                            <td>@include('commission::partials.standing')</td>
                            <td class="text-right"><a href="{{ route('admin.seller_dues.show', $account->business_id) }}" class="btn-link !text-indigo-700">{{ __('ui.view') }}</a></td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        <div class="mt-4">{{ $accounts->links() }}</div>
    @endif
</x-layouts.admin>
