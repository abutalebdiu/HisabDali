{{--
    M13.02 Cashbook lines (day view and the expanded day of the range view).
    Written by hand: document, party, description, in, out, balance; the late
    chip with the document's own date (BR-POST-08); one own-transfer line in
    "সব টাকা" (MSG-M13.02-07); owner money shown only as "মালিকের লেনদেন" to
    others (FR-M13.02-06). Each line opens its voucher or ledger entry.
--}}
@php
    use App\Modules\Ledger\Support\Money;
    use App\Support\Display;
    \App\Modules\Vouchers\Support\VoucherAccess::know(array_column($lines, 'voucher_id')); // asked once, not for each line
    $link = function (array $line) {
        if ($line['owner_only']) {
            return null;
        }
        $routes = ['expense' => 'panel.expenses.show', 'income' => 'panel.incomes.show'];
        if ($line['voucher_id'] && isset($routes[$line['voucher_type']]) && \App\Modules\Vouchers\Support\VoucherAccess::canView($line['voucher_type'])) {
            return route($routes[$line['voucher_type']], $line['voucher_id']);
        }
        if ($line['voucher_id'] && Route::has('panel.vouchers.show')) {
            return \App\Modules\Vouchers\Support\VoucherAccess::mayOpen((string) $line['voucher_id']) ? route('panel.vouchers.show', $line['voucher_id']) : null;
        }
        return \App\Support\Access\Access::allows('core.ledger.account.view') ? route('panel.journal.show', $line['entry_id']) : null;
    };
    $what = function (array $line) {
        if ($line['owner_only']) {
            return __('cashbook.owner_money');
        }
        return implode(' · ', array_filter([
            $line['voucher_type'] ? (Lang::has('cashbook.types.'.$line['voucher_type']) ? __('cashbook.types.'.$line['voucher_type']) : \App\Modules\Vouchers\Support\Vouchers::label($line['voucher_type'])) : null,
            $line['description'],
            $line['party'],
        ]));
    };
@endphp

<ul class="divide-y sm:hidden">
    @foreach ($lines as $line)
        <li class="py-3">
            <div class="flex items-start justify-between gap-2">
                <div class="min-w-0">
                    @php $url = $link($line); @endphp
                    <p class="text-sm font-medium">@if ($url)<a href="{{ $url }}" class="text-emerald-700 hover:underline">{{ $line['number'] ?? __('cashbook.entry') }}</a>@else{{ $line['number'] ?? __('cashbook.entry') }}@endif</p>
                    <p class="text-sm text-gray-700">{{ $what($line) }}</p>
                    @if ($line['transfer'])
                        <p class="text-xs text-gray-500">{{ __('cashbook.own_transfer', ['from' => $line['transfer']['from'], 'to' => $line['transfer']['to'], 'amount' => Money::show($line['transfer']['amount'])]) }}</p>
                    @endif
                    @if ($line['late'])
                        <span class="mt-1 inline-block rounded-full bg-amber-100 text-amber-800 px-2 py-0.5 text-xs">{{ __('cashbook.late', ['date' => $line['voucher_date'] ? Display::date(\Carbon\Carbon::parse($line['voucher_date'])) : '—']) }}</span>
                    @endif
                    @if ($line['reversal'])
                        <span class="mt-1 inline-block rounded-full bg-gray-200 text-gray-700 px-2 py-0.5 text-xs">{{ __('cashbook.reversal') }}</span>
                    @endif
                </div>
                <div class="text-right shrink-0 text-sm">
                    @if ($line['in'] > 0)<p class="text-emerald-700">+{{ Money::show($line['in']) }}</p>@endif
                    @if ($line['out'] > 0)<p class="text-rose-700">−{{ Money::show($line['out']) }}</p>@endif
                    @if ($line['in'] === 0 && $line['out'] === 0)<p class="text-gray-500">{{ __('cashbook.no_effect') }}</p>@endif
                    <p @class(['text-xs', 'text-rose-700' => $line['balance'] < 0, 'text-gray-500' => $line['balance'] >= 0])>{{ Money::signed($line['balance']) }}</p>
                </div>
            </div>
        </li>
    @endforeach
</ul>

<div class="overflow-x-auto hidden sm:block">
    <table class="table">
        <thead>
            <tr>
                <th>{{ __('cashbook.document') }}</th>
                <th>{{ __('cashbook.description') }}</th>
                <th class="text-right">{{ __('cashbook.in') }}</th>
                <th class="text-right">{{ __('cashbook.out') }}</th>
                <th class="text-right">{{ __('cashbook.balance') }}</th>
            </tr>
        </thead>
        <tbody>
            @foreach ($lines as $line)
                @php $url = $link($line); @endphp
                <tr>
                    <td class="whitespace-nowrap text-sm">@if ($url)<a href="{{ $url }}" class="text-emerald-700 hover:underline">{{ $line['number'] ?? __('cashbook.entry') }}</a>@else{{ $line['number'] ?? __('cashbook.entry') }}@endif</td>
                    <td class="text-sm">
                        {{ $what($line) }}
                        @if ($line['transfer'])
                            <span class="block text-xs text-gray-500">{{ __('cashbook.own_transfer', ['from' => $line['transfer']['from'], 'to' => $line['transfer']['to'], 'amount' => Money::show($line['transfer']['amount'])]) }}</span>
                        @endif
                        @if ($line['late'])
                            <span class="rounded-full bg-amber-100 text-amber-800 px-2 py-0.5 text-xs">{{ __('cashbook.late', ['date' => $line['voucher_date'] ? Display::date(\Carbon\Carbon::parse($line['voucher_date'])) : '—']) }}</span>
                        @endif
                        @if ($line['reversal'])
                            <span class="rounded-full bg-gray-200 text-gray-700 px-2 py-0.5 text-xs">{{ __('cashbook.reversal') }}</span>
                        @endif
                    </td>
                    <td class="text-right whitespace-nowrap text-emerald-700">{{ $line['in'] > 0 ? Money::show($line['in']) : '' }}</td>
                    <td class="text-right whitespace-nowrap text-rose-700">{{ $line['out'] > 0 ? Money::show($line['out']) : '' }}</td>
                    <td @class(['text-right whitespace-nowrap', 'text-rose-700' => $line['balance'] < 0])>{{ Money::signed($line['balance']) }}</td>
                </tr>
            @endforeach
        </tbody>
    </table>
</div>
