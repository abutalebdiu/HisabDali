{{-- M18.11 Payouts to sellers (admin). Needs $payouts, $counts, $state, $search, $ready, $sellers, $accounts. Added by hand (batch 16). --}}
@php
    use App\Modules\Ledger\Support\Money; use App\Modules\SellerPayouts\Models\SellerPayout; use App\Support\Display;
@endphp
<x-layouts.admin :title="__('seller_payout.title')">
    @include('seller_payouts::partials.nav', ['here' => 'list'])
    <h1 class="mb-1 text-xl font-semibold sm:text-2xl">{{ __('seller_payout.title') }}</h1>
    <p class="mb-4 max-w-3xl text-sm text-gray-600">{{ __('seller_payout.intro') }}</p>

    @if ($ready->isNotEmpty())
        <section class="card mb-4 text-sm">
            <div class="flex flex-wrap items-center justify-between gap-3">
                <h2 class="font-semibold">{{ __('seller_payout.ready', ['sellers' => Display::number($ready->count()), 'amount' => Money::show((int) $ready->sum('paisa'))]) }}</h2>
                @allowed('admin.seller_payout.settle')
                <form method="POST" action="{{ route('admin.seller_payouts.make') }}">@csrf<button type="submit" class="btn-primary !bg-indigo-600 hover:!bg-indigo-700">{{ __('seller_payout.make') }}</button></form>
                @endallowed
            </div>
            <ul class="mt-2 divide-y divide-gray-100">
                @foreach ($ready->take(20) as $row)
                    @php $account = $accounts[$row->business_id] ?? null; @endphp
                    <li class="flex flex-wrap justify-between gap-2 py-1"><span>{{ $sellers[$row->business_id] ?? '' }} · {{ __('site.checkout.payments.'.$row->gateway.'.title') }} · {{ __('cod.orders', ['count' => Display::number($row->n)]) }}@if (! $account?->isUsable()) <span class="text-amber-800">{{ __('seller_payout.'.($account === null ? 'no_account' : 'too_new')) }}</span>@endif</span><span>{{ Money::show((int) $row->paisa) }}</span></li>
                @endforeach
            </ul>
        </section>
    @endif

    <div class="mb-4 flex flex-wrap items-center gap-2 text-sm">
        @foreach (SellerPayout::STATES as $key)
            <a href="{{ route('admin.seller_payouts.index', array_filter(['show' => $key, 'q' => $search])) }}" @class(['whitespace-nowrap rounded-full px-3 py-1 ring-1 ring-inset', 'bg-indigo-600 text-white ring-indigo-600' => $state === $key, 'bg-white text-gray-700 ring-gray-200 hover:bg-gray-50' => $state !== $key])>{{ __('seller_payout.states.'.$key) }} {{ Display::number($counts[$key]->n ?? 0) }}</a>
        @endforeach
        <form method="GET" action="{{ route('admin.seller_payouts.index') }}" class="flex w-full gap-2 sm:ml-auto sm:w-auto" role="search">
            <input type="hidden" name="show" value="{{ $state }}">
            <input type="search" name="q" value="{{ $search }}" placeholder="{{ __('seller_payout.search') }}" class="input sm:w-64" aria-label="{{ __('ui.search') }}">
            <button type="submit" class="btn-secondary">{{ __('ui.search') }}</button>
        </form>
    </div>
    @if ($state === SellerPayout::APPROVED && $payouts->isNotEmpty())
        @allowed('admin.seller_payout.settle')
        <p class="mb-3 text-sm"><a href="{{ route('admin.seller_payouts.files') }}" class="btn-secondary">{{ __('seller_payout.bank_file') }}</a> <span class="text-gray-600">{{ __('seller_payout.bank_file_help') }}</span></p>
        @endallowed
    @endif
    @if ($payouts->isEmpty())
        <p class="card text-gray-600">{{ $search === '' ? __('seller_payout.empty') : __('ui.no_match') }}</p>
    @else
        <div class="card overflow-x-auto p-0">
            <table class="table">
                <thead><tr><th>{{ __('seller_payout.fields.number') }}</th><th>{{ __('online_payment.fields.seller') }}</th><th>{{ __('seller_payout.fields.account') }}</th><th class="text-right">{{ __('seller_payout.fields.orders') }}</th><th class="text-right">{{ __('seller_payout.fields.net_paisa') }}</th><th>{{ __('online_payment.fields.reference') }}</th></tr></thead>
                <tbody>
                    @foreach ($payouts as $payout)
                        <tr>
                            <td class="whitespace-nowrap"><a href="{{ route('admin.seller_payouts.show', $payout->number) }}" class="btn-link !px-0 font-mono !text-indigo-700">{{ $payout->number }}</a><span class="block text-xs text-gray-500">{{ $payout->gatewayLabel() }}</span></td>
                            <td>{{ $payout->business?->name }}</td>
                            <td>{{ $payout->account?->short() }}</td>
                            <td class="text-right">{{ Display::number($payout->orders) }}</td>
                            <td class="whitespace-nowrap text-right font-semibold">{{ Money::show($payout->net_paisa) }}</td>
                            <td>@if ($payout->sent_on){{ Display::digits($payout->sent_on->format('d-m-Y')) }} · <span class="font-mono">{{ $payout->reference }}</span>@endif</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        <div class="mt-4">{{ $payouts->links() }}</div>
    @endif
</x-layouts.admin>
