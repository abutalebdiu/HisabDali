{{--
    M18.01 Who has the money (/panel/seller/money). Needs $business,
    $summary, $counts, $tab, $search, $records. Added by hand (batch 14).
--}}
@php
    use App\Modules\Cod\Controllers\CodRecordController; use App\Modules\Cod\Models\CodRecord; use App\Modules\Ledger\Support\Money; use App\Modules\SellerOrders\Support\SellerOrders; use App\Support\Display;
    $day = fn ($at) => Display::digits(\Illuminate\Support\Carbon::parse($at)->timezone('Asia/Dhaka')->format('d-m-Y'));
@endphp
<x-layouts.panel :title="__('cod.title')">
    <h1 class="text-xl font-semibold">{{ __('cod.title') }}</h1>
    <p class="mt-1 mb-4 max-w-2xl text-sm text-gray-600">{{ __('cod.intro') }}</p>
    @allowed('commerce.seller.remit.view')
    <p class="mb-4"><a href="{{ route('panel.cod_remits.index') }}" class="btn-secondary">{{ __('cod_remit.title') }}</a></p>
    @endallowed

    <dl class="mb-4 grid gap-3 sm:grid-cols-3">
        @foreach (['carried' => $summary['carried']->sum('paisa'), 'owed' => $summary['owed']['paisa'], 'waiting' => $summary['waiting']['paisa']] as $key => $paisa)
            <div class="card"><dt class="text-sm text-gray-600">{{ __('cod.tabs.'.$key) }}</dt><dd class="text-xl font-semibold">{{ Money::show($paisa) }}</dd><dd class="text-xs text-gray-500">{{ __('cod.orders', ['count' => Display::number($counts[$key])]) }}</dd></div>
        @endforeach
    </dl>

    @if ($summary['carried']->isNotEmpty())
        <section class="card mb-4 text-sm">
            <h2 class="mb-2 font-semibold">{{ __('cod.holders') }}</h2>
            <ul class="divide-y divide-gray-100">
                @foreach ($summary['carried'] as $holder)
                    <li class="flex flex-wrap items-center justify-between gap-2 py-2">
                        <span><a href="{{ route('panel.cod_records.index', ['tab' => 'carried', 'q' => $holder['name']]) }}" class="btn-link !px-0">{{ $holder['name'] }}</a>
                            <span class="block text-xs text-gray-500">{{ __('cod.orders', ['count' => Display::number($holder['n'])]) }} · {{ __('cod.since', ['day' => $day($holder['since'])]) }}</span></span>
                        <span class="font-medium">{{ Money::show($holder['paisa']) }}@if ($holder['mobile']) <a href="tel:{{ $holder['mobile'] }}" class="btn-link">{{ __('seller_order.call') }}</a>@endif</span>
                    </li>
                @endforeach
            </ul>
        </section>
    @endif

    <nav class="mb-3 flex flex-wrap gap-2 text-sm">
        @foreach (array_keys(CodRecordController::TABS) as $key)
            <a href="{{ route('panel.cod_records.index', ['tab' => $key]) }}" @class(['rounded-full px-3 py-1', 'bg-emerald-600 text-white' => $tab === $key, 'bg-gray-100 text-gray-700 hover:bg-gray-200' => $tab !== $key]) @if ($tab === $key) aria-current="page" @endif>{{ __('cod.tabs.'.$key) }}@if (isset($counts[$key])) ({{ Display::number($counts[$key]) }})@endif</a>
        @endforeach
    </nav>
    <form method="GET" class="mb-4 flex gap-2" role="search">
        <input type="hidden" name="tab" value="{{ $tab }}">
        <input type="search" name="q" value="{{ $search }}" placeholder="{{ __('cod.search') }}" class="input max-w-sm" aria-label="{{ __('cod.search') }}">
        <button type="submit" class="btn-secondary">{{ __('ui.search') }}</button>
    </form>

    @if ($records->isEmpty())
        <p class="card text-gray-600">{{ __('cod.empty') }}</p>
    @else
        <div class="card overflow-x-auto p-0">
            <table class="table">
                <thead><tr><th>{{ __('cod.columns.order') }}</th><th>{{ __('cod.columns.buyer') }}</th><th>{{ __('cod.columns.holder') }}</th><th>{{ __('cod.columns.since') }}</th><th class="text-right">{{ __('cod.columns.amount') }}</th></tr></thead>
                <tbody>
                    @foreach ($records as $record)
                        <tr>
                            <td><a href="{{ route('panel.seller_orders.show', $record->seller_order_id) }}" class="btn-link !px-0 font-mono">{{ $record->order?->number }}</a></td>
                            <td>{{ $record->order?->buyer_name }}</td>
                            <td>{{ in_array($record->state, [CodRecord::CARRIED, CodRecord::WAITING], true) ? $record->holderText() : __('cod.who.'.$record->state) }}</td>
                            <td class="whitespace-nowrap">{{ $day($record->since) }}</td>
                            <td class="whitespace-nowrap text-right">{{ Money::show(match (true) {
                                $record->state === CodRecord::RECEIVED => $record->received_paisa,
                                $record->state === CodRecord::WAITING || $record->order === null => $record->amount_paisa,
                                default => SellerOrders::leftToPay($business, $record->order),
                            }) }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        <div class="mt-4">{{ $records->links() }}</div>
    @endif
</x-layouts.panel>
