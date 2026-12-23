{{-- M42.04 What one person's month is made of. Needs $lines, $changes, $sum (or null), $mayRemove, $links (to the bills). Added by hand (batch 26). --}}
@php use App\Modules\Ledger\Support\Money; use App\Modules\SalonCommission\Support\CommissionReport; use App\Modules\SalonCommission\Support\Rules; use App\Support\Display; use Illuminate\Support\Carbon; @endphp
<section class="card mb-4 max-w-3xl !p-0 text-sm" aria-labelledby="lines-title">
    <h2 id="lines-title" class="px-4 pt-3 font-semibold">{{ __('salon_commission.one.lines') }}</h2>
    @if ($lines === [])<p class="px-4 py-3 text-gray-600">{{ __('salon_commission.one.no_lines') }}</p>@endif
    <ul class="divide-y divide-gray-100">
        @foreach ($lines as $line)
            @php $real = CommissionReport::sign($line) * $line['amount_paisa']; $minus = $real < 0; @endphp
            <li class="flex items-start justify-between gap-3 px-4 py-2.5">
                <span class="min-w-0"><span class="font-medium">{{ CommissionReport::what($line) }}</span>
                    <span class="block text-xs text-gray-600">{{ Display::date(Carbon::parse($line['day'])) }} · @if ($links)<a href="{{ route('panel.salon_bills.show', $line['salon_bill_id']) }}" class="hover:underline">{{ Display::digits((string) $line['bill_number']) }}</a>@else{{ Display::digits((string) $line['bill_number']) }}@endif · {{ __('salon_commission.one.of', ['net' => Money::show($line['net_paisa'])]) }}</span>
                    <span class="block text-xs text-gray-600">{{ Rules::why($line['rules']) }}</span></span>
                <span @class(['shrink-0 font-semibold', 'text-red-700' => $minus])>{{ $minus ? Money::signed($real) : Money::show($real) }}</span>
            </li>
        @endforeach
        @foreach ($changes as $change)
            <li class="flex items-start justify-between gap-3 px-4 py-2.5">
                <span class="min-w-0"><span class="font-medium">{{ __('salon_commission.by_hand') }}: {{ $change->reason }}</span><span class="block text-xs text-gray-600">{{ __('salon_commission.one.by_whom', ['name' => $change->creator?->name ?? '']) }}</span>
                    @if ($mayRemove)<form method="POST" action="{{ route('panel.salon_commission.changes.destroy', $change) }}" class="print:hidden">@csrf @method('DELETE')<button type="submit" class="btn-link !px-0 !py-1 text-xs">{{ __('salon_commission.one.remove') }}</button></form>@endif</span>
                <span @class(['shrink-0 font-semibold', 'text-red-700' => $change->amount_paisa < 0])>{{ Money::signed($change->amount_paisa) }}</span>
            </li>
        @endforeach
        @if (($sum['carried'] ?? 0) !== 0)<li class="flex justify-between gap-3 px-4 py-2.5"><span>{{ __('salon_commission.columns.carried') }}</span><span class="font-semibold">{{ Money::signed(-$sum['carried']) }}</span></li>@endif
        @if ($sum !== null)<li class="flex justify-between gap-3 px-4 py-3 text-base font-semibold"><span>{{ __('salon_commission.columns.total') }}</span><span>{{ $sum['total'] < 0 ? Money::signed($sum['total']) : Money::show($sum['total']) }}</span></li>@endif
    </ul>
</section>
