{{-- M24.09 Courier companies and what is stuck (/admin/delivery_desk/couriers). Needs $from, $to, $district, $rows, $elsewhere, $courier, $search, $stuck. Added by hand (batch 17). --}}
@php
    use App\Modules\DeliveryDesk\Support\DeskFigures; use App\Modules\Ledger\Support\Money; use App\Support\Access\Access; use App\Support\Display;
    $time = fn ($at) => $at ? Display::digits($at->copy()->timezone('Asia/Dhaka')->format('d-m-Y H:i')) : '—';
    $keep = array_filter(['from' => $from, 'to' => $to, 'district' => $district]);
@endphp
<x-layouts.admin :title="__('delivery_desk.tabs.couriers')">
    @include('delivery_desk::_top', ['active' => 'couriers'])
    <div class="mb-2 flex flex-wrap gap-2"><a href="{{ route('admin.delivery_desk.csv', $keep) }}" class="btn-secondary">{{ __('delivery_desk.csv') }}</a><a href="{{ route('admin.couriers.index') }}" class="btn-secondary">{{ __('couriers.title') }}</a></div>
    <div class="card overflow-x-auto p-0">
        <table class="table">
            <thead><tr>@foreach (['courier', 'sent', 'delivered', 'back', 'back_percent', 'hours', 'away', 'silent', 'accounts', 'held'] as $c)<th @class(['text-right' => $c !== 'courier'])>{{ __('delivery_desk.columns.'.$c) }}</th>@endforeach</tr></thead>
            <tbody>
                @foreach ($rows as $row)
                    <tr>
                        <td><a href="{{ route('admin.couriers.show', $row->courier) }}" class="text-indigo-700 hover:underline">{{ $row->courier->label() }}</a>@unless ($row->courier->active) <span class="text-xs text-gray-500">({{ __('delivery_desk.off') }})</span>@endunless</td>
                        <td class="text-right">{{ Display::number($row->sent) }}</td><td class="text-right">{{ Display::number($row->delivered) }}</td><td class="text-right">{{ Display::number($row->back) }}</td>
                        <td class="text-right">{{ ($p = DeskFigures::backPercent($row)) === null ? '—' : Display::number($p).'%' }}</td>
                        <td class="text-right">{{ $row->hours === null ? '—' : Display::digits((string) $row->hours) }}</td>
                        <td class="text-right">{{ Display::number($row->away) }}</td>
                        <td @class(['text-right', 'text-rose-700' => $row->silent + $row->asked > 0])><a href="{{ route('admin.delivery_desk.couriers', $keep + ['courier' => $row->courier->key]) }}#stuck">{{ Display::number($row->silent + $row->asked) }}</a></td>
                        <td class="text-right">{{ Display::number($row->accounts) }}@if ($row->bad_keys > 0)<span class="block text-xs text-rose-700">{{ __('delivery_desk.bad_keys', ['count' => Display::number($row->bad_keys)]) }}</span>@endif</td>
                        <td class="whitespace-nowrap text-right">{{ Money::show($row->held_paisa) }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
    <p class="mt-2 text-sm text-gray-600">{{ __('delivery_desk.now_note') }} @if ($elsewhere > 0){{ __('delivery_desk.elsewhere', ['amount' => Money::show($elsewhere)]) }}@endif @if (Access::allows('admin.cod_remit.view'))<a href="{{ route('admin.cod_remits.index') }}" class="text-indigo-700 hover:underline">{{ __('cod_remit.admin.title') }}</a>@endif</p>

    <section id="stuck" class="mt-6">
        <h2 class="font-semibold">{{ __('delivery_desk.stuck') }}@if ($courier): {{ $courier->label() }} <a href="{{ route('admin.delivery_desk.couriers', $keep) }}#stuck" class="btn-link text-sm">{{ __('ui.clear') }}</a>@endif</h2>
        <form method="GET" action="{{ route('admin.delivery_desk.couriers') }}#stuck" class="my-3 flex flex-wrap gap-2" role="search">
            @foreach ($keep + array_filter(['courier' => $courier?->key]) as $k => $v)<input type="hidden" name="{{ $k }}" value="{{ $v }}">@endforeach
            <input type="search" name="q" value="{{ $search }}" placeholder="{{ __('delivery_desk.search') }}" class="input max-w-sm" aria-label="{{ __('ui.search') }}">
            <button type="submit" class="btn-secondary">{{ __('ui.search') }}</button>
        </form>
        @if ($stuck->isEmpty())
            <p class="card text-gray-600">{{ __('delivery_desk.none_stuck') }}</p>
        @else
            <ul class="space-y-2">
                @foreach ($stuck as $parcel)
                    <li class="card flex flex-wrap items-center gap-2 text-sm">
                        <span class="min-w-0 flex-1">@if (Access::allows('admin.shop_order.view') && $parcel->order)<a href="{{ route('admin.shop_orders.show', $parcel->order) }}" class="font-mono text-indigo-700 hover:underline">{{ $parcel->order->number }}</a>@else<span class="font-mono">{{ $parcel->order?->number }}</span>@endif · {{ $parcel->courier->label() }} <span class="font-mono text-gray-600">{{ $parcel->shownNo() }}</span>
                            <span class="block text-gray-600">{{ $parcel->business?->name }} · {{ $parcel->order?->areaLabel() }} · {{ Display::digits((string) $parcel->order?->maskedMobile()) }} · {{ __('parcel.last_news', ['time' => $time($parcel->moved_at)]) }}</span></span>
                        @include('couriers::partials.state')
                    </li>
                @endforeach
            </ul>
            <div class="mt-4">{{ $stuck->links() }}</div>
        @endif
    </section>
</x-layouts.admin>
