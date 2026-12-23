{{-- M38.05 Entries written later than their day, as a table. Needs $rows (BackdatedList), $names, $links (false on paper). Added by hand (batch 22). --}}
@php
    use App\Modules\Ledger\Support\Money; use App\Support\Access\Access; use App\Support\Display; use Illuminate\Support\Carbon;
    $see = $links && Access::allows('transport.collection.deposit.view');
    $c = fn (string $k) => __('daily_backdated.columns.'.$k);
    $td = 'px-2 py-1.5';
@endphp
<table class="w-full border-collapse text-left">
    <thead><tr class="border-b border-gray-300 align-bottom"><th class="{{ $td }}">{{ $c('written') }}</th><th class="{{ $td }}">{{ $c('day') }}</th><th class="{{ $td }}">{{ $c('days') }}</th><th class="{{ $td }}">{{ $c('what') }}</th><th class="{{ $td }}">{{ $c('driver') }}</th><th class="{{ $td }} text-right">{{ $c('amount') }}</th><th class="{{ $td }}">{{ $c('by') }}</th><th class="{{ $td }}">{{ $c('reason') }}</th></tr></thead>
    <tbody>
        @foreach ($rows as $row)
            @php $driver = $names['drivers'][$row->party_id] ?? null; $what = __('daily_backdated.kinds.'.$row->kind); @endphp
            <tr class="border-b border-gray-100 align-top">
                <td class="{{ $td }} whitespace-nowrap">{{ Display::digits(Carbon::parse($row->written_at, 'UTC')->timezone('Asia/Dhaka')->format('d-m-Y H:i')) }}</td>
                <td class="{{ $td }} whitespace-nowrap">@if ($see)<a href="{{ route('panel.daily_deposits.index', ['day' => substr($row->day, 0, 10)]) }}" class="hover:underline">{{ Display::date(Carbon::parse($row->day)) }}</a>@else{{ Display::date(Carbon::parse($row->day)) }}@endif</td>
                <td class="{{ $td }} font-medium text-amber-800">{{ Display::number((int) $row->days) }}</td>
                <td class="{{ $td }}">@if ($see && $row->voucher_id)<a href="{{ route('panel.vouchers.show', $row->voucher_id) }}" class="hover:underline">{{ $what }}</a>@else{{ $what }}@endif @if ($row->status === 'reversed')<span class="text-xs text-gray-500">({{ __('daily_backdated.reversed') }})</span>@endif</td>
                <td class="{{ $td }}">@if ($see && $driver)<a href="{{ route('panel.daily_deposits.driver', $driver) }}" class="hover:underline">{{ $names['parties'][$row->party_id] ?? '' }}</a>@else{{ $names['parties'][$row->party_id] ?? '' }}@endif<p class="text-xs text-gray-500">{{ $names['vehicles'][$row->asset_id] ?? '' }}</p></td>
                <td class="{{ $td }} whitespace-nowrap text-right">{{ $row->paisa === null ? '—' : Money::show((int) $row->paisa) }}</td>
                <td class="{{ $td }}">{{ $names['people'][$row->by_id] ?? '—' }}</td>
                <td class="{{ $td }}">{{ $row->reason ?: __('daily_backdated.no_reason') }}</td>
            </tr>
        @endforeach
    </tbody>
</table>
