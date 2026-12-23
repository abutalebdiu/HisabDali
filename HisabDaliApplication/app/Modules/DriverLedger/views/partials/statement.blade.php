{{-- M38.06 The account of a driver as a table that fits a phone. Needs $book (DriverBook::statement), $mine (the driver reads it: no links into the books). Added by hand (batch 24). --}}
@php
    use App\Modules\DriverLedger\Support\DriverBook; use App\Modules\Ledger\Support\Money; use App\Modules\Vouchers\Support\VoucherAccess; use App\Support\Display; use Illuminate\Support\Carbon;
    $c = fn (string $k) => __('driver_ledger.cols.'.$k);
    $date = fn (string $d) => Display::date(Carbon::parse($d));
    $n = 'px-2 py-1.5 text-right whitespace-nowrap';
    $up = array_sum(array_column($book['rows'], 'up'));
    $down = array_sum(array_column($book['rows'], 'down'));
@endphp
<table class="w-full border-collapse text-left text-sm">
    <thead><tr class="border-b border-gray-300 align-bottom text-xs sm:text-sm"><th class="px-2 py-1.5">{{ $c('what') }}</th><th class="{{ $n }}">{{ $c('up') }}</th><th class="{{ $n }}">{{ $c('down') }}</th><th class="{{ $n }}">{{ $c('running') }}</th></tr></thead>
    <tbody>
        <tr class="border-b border-gray-100 bg-gray-50"><td class="px-2 py-1.5">{{ __('driver_ledger.opening') }} <span class="text-xs text-gray-500">({{ $date($book['from']) }})</span></td><td></td><td></td><td class="{{ $n }} font-medium">{{ Money::signed($book['opening']) }}</td></tr>
        @foreach ($book['rows'] as $r)
            <tr class="border-b border-gray-100 align-top">
                <td class="px-2 py-1.5"><span class="text-xs text-gray-500">{{ $date($r['day']) }}</span> <span @class(['font-medium', 'text-emerald-800' => in_array($r['kind'], ['deposit', 'brought'], true), 'text-violet-800' => in_array($r['kind'], ['waiver', 'write_off'], true), 'text-amber-900' => $r['kind'] === 'share'])>{{ DriverBook::word($r) }}@if ($r['income'] > 0) {{ Money::show($r['income']) }}@endif</span>
                    @php $more = DriverBook::more($r, $date); @endphp
                    <span class="block text-xs text-gray-500">{{ $more }}@if ($more !== '' && $r['number']) · @endif @if (! $mine && $r['voucher_id'] && VoucherAccess::canView($r['type']))<a href="{{ route('panel.vouchers.show', $r['voucher_id']) }}" class="hover:underline">{{ Display::digits((string) $r['number']) }}</a>@else{{ Display::digits((string) $r['number']) }}@endif</span></td>
                <td class="{{ $n }}">{{ $r['up'] ? Money::show($r['up']) : '' }}</td><td class="{{ $n }} text-emerald-800">{{ $r['down'] ? Money::show($r['down']) : '' }}</td><td class="{{ $n }} font-medium">{{ Money::signed($r['running']) }}</td>
            </tr>
        @endforeach
        @if ($book['rows'] === [])<tr><td colspan="4" class="px-2 py-3 text-gray-600">{{ __('driver_ledger.nothing') }}</td></tr>@endif
    </tbody>
    <tfoot><tr class="border-t border-gray-300 font-semibold"><td class="px-2 py-1.5">{{ __('driver_ledger.closing') }} <span class="text-xs font-normal text-gray-500">({{ $date($book['to']) }})</span></td><td class="{{ $n }}">{{ Money::show($up) }}</td><td class="{{ $n }}">{{ Money::show($down) }}</td><td class="{{ $n }}">{{ Money::signed($book['closing']) }}</td></tr></tfoot>
</table>
@if ($book['sums']['income'] > 0)<p class="help px-2">{{ __('driver_ledger.brought_help') }}</p>@endif
@if ($book['folded'] !== [])
    <details class="px-2 py-2 text-sm text-gray-600">
        <summary class="cursor-pointer">{{ __('driver_ledger.folded', ['count' => Display::number(count($book['folded']))]) }}</summary>
        <p class="help">{{ __('driver_ledger.folded_help') }}</p>
        <ul class="mt-1 space-y-1">@foreach ($book['folded'] as $f)<li>{{ __('driver_ledger.folded_line', ['day' => $date($f['day']), 'what' => DriverBook::word($f), 'amount' => Money::show($f['amount']), 'back' => $date($f['back_on'])]) }}</li>@endforeach</ul>
    </details>
@endif
