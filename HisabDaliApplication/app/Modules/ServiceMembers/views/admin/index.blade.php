{{-- M81.16 Members of services (/admin/service_members): transaction IDs to compare first, then money to give back. Needs $rows, $tab, $search, $counts, $selling. Added by hand (batch 48). --}}
@php use App\Modules\ServiceMembers\Models\ServiceMembership; use App\Modules\Ledger\Support\Money; use App\Support\Display; @endphp
<x-layouts.admin :title="__('service_members.admin.title')">
    @include('service_members::admin.nav', ['at' => 'members'])
    <h1 class="text-xl font-semibold">{{ __('service_members.admin.title') }}</h1>
    <p class="mt-1 mb-4 max-w-3xl text-sm text-gray-600">{{ __('service_members.admin.intro') }}</p>
    @unless ($selling)<p class="mb-4 max-w-3xl rounded-lg bg-amber-50 px-3 py-2 text-sm text-amber-900">{{ __('service_members.admin.not_selling') }}</p>@endunless

    <nav class="mb-4 flex flex-wrap gap-2" aria-label="{{ __('service_members.admin.title') }}">
        @foreach ($counts as $key => $n)
            <a href="{{ route('admin.service_members.index', array_filter(['show' => $key, 'q' => $search])) }}" @if ($tab === $key) aria-current="page" @endif
               @class(['rounded-full px-3 py-1.5 text-sm ring-1 ring-inset', 'bg-indigo-600 text-white ring-indigo-600' => $tab === $key, 'bg-white text-gray-700 ring-gray-300 hover:bg-gray-50' => $tab !== $key])>{{ __('service_members.admin.tabs.'.$key) }} ({{ Display::number($n) }})</a>
        @endforeach
    </nav>
    <form method="GET" action="{{ route('admin.service_members.index') }}" class="mb-4 flex gap-2" role="search">
        <input type="hidden" name="show" value="{{ $tab }}">
        <input type="search" name="q" value="{{ $search }}" placeholder="{{ __('service_members.admin.search') }}" class="input max-w-sm" aria-label="{{ __('ui.search') }}">
        <button type="submit" class="btn-secondary">{{ __('ui.search') }}</button>
    </form>

    @if ($rows->isEmpty())
        <p class="card text-gray-600">{{ __('service_members.admin.empty') }}</p>
    @else
        <div class="card overflow-x-auto p-0">
            <table class="table">
                <thead><tr><th>{{ __('service_members.order.number') }}</th><th>{{ __('service_members.admin.person') }}</th><th>{{ __('service_members.admin.what') }}</th><th>{{ __('invoice_payments.fields.txn_id') }}</th><th class="text-right">{{ __('service_members.order.total') }}</th><th>{{ __('service_members.admin.stage') }}</th><th></th></tr></thead>
                <tbody>
                    @foreach ($rows as $order)
                        <tr>
                            <td class="whitespace-nowrap"><span class="font-mono">{{ $order->number }}</span><span class="block text-xs text-gray-600">{{ ServiceMembership::day($order->created_at) }}</span></td>
                            <td>{{ $order->user?->name }}</td>
                            <td>{{ $order->what() }}@if ($order->isPaid())<span class="block text-xs text-gray-600">{{ ServiceMembership::day($order->starts_on) }} – {{ ServiceMembership::day($order->lastDay()) }}</span>@endif @if ($order->service_office_id)<span class="block text-xs text-gray-600">{{ __('service_members.admin.office') }}</span>@endif</td>
                            <td class="font-mono text-xs">{{ $order->payments->first()?->txn_id ?? '—' }}</td>
                            <td class="whitespace-nowrap text-right">{{ $order->totalText() }}@if ($order->back_state === ServiceMembership::DUE)<span class="block text-xs text-rose-700">{{ __('service_members.admin.to_give', ['amount' => Money::show((int) $order->back_paisa)]) }}</span>@endif</td>
                            <td>@include('service_members::partials.stage')</td>
                            <td class="text-right"><a href="{{ route('admin.service_members.show', $order) }}" class="btn-link">{{ __('ui.view') }}</a></td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        <div class="mt-4">{{ $rows->links() }}</div>
    @endif
</x-layouts.admin>
