{{-- M64.02 What happened, the latest first. Needs $rows; $names (site by voucher), $untie (site id: sales can be taken off it). Added by hand (batch 38). --}}
@php use App\Modules\Ledger\Support\Money; use App\Support\Display; @endphp
<ul class="card divide-y divide-gray-100 !py-1 text-sm">
    @foreach ($rows as $row)
        <li class="flex items-start justify-between gap-3 py-2.5">
            <span class="min-w-0"><span class="font-medium">@if ($row['link'])<a href="{{ route('panel.vouchers.show', $row['voucher_id']) }}" class="underline decoration-gray-300">{{ $row['what'] }}</a>@else{{ $row['what'] }}@endif</span>
                @if ($row['said'] !== '')<span class="block break-words text-gray-700">{{ $row['said'] }}</span>@endif
                <span class="block text-xs text-gray-600">{{ implode(' · ', array_filter([Display::date(\Carbon\CarbonImmutable::parse($row['day'])), $row['number'], $names[$row['voucher_id']] ?? null])) }}</span>
                @if (($untie ?? null) && $row['type'] === 'sale')<form method="POST" action="{{ route('panel.site_credits.untie', [$untie, $row['voucher_id']]) }}" class="print:hidden">@csrf @method('DELETE')<button type="submit" class="btn-link !px-0 text-xs">{{ __('site_credits.untie') }}</button></form>@endif</span>
            <span class="shrink-0 text-right">
                @if ($row['change'] !== 0)<span class="block">{{ $row['change'] > 0 ? '+' : '−' }}{{ Money::show(abs($row['change'])) }}</span>@endif
                @if ($row['type'] === 'sale' && $row['sum'] !== $row['change'])<span class="block text-xs text-gray-600">{{ __('site_credits.of_sum', ['sum' => Money::show($row['sum'])]) }}</span>@endif
                <span class="block text-xs text-gray-600">{{ __($row['left'] < 0 ? 'site_credits.ahead' : 'site_credits.owed') }} {{ Money::show(abs($row['left'])) }}</span>
            </span>
        </li>
    @endforeach
</ul>
