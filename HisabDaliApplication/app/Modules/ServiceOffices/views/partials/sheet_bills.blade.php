{{-- M81.16 The account of a month of an office. Needs $office and what OfficeBills::of() gives. No mobile number and no address. Added by hand (batch 48). --}}
@php use App\Modules\Ledger\Support\Money; use App\Modules\ServiceBookings\Support\BookingWords as W; use App\Modules\ServiceOffices\Support\OfficeBills; use App\Support\Display; $t = fn (string $k, array $v = []) => __('service_offices.bills.'.$k, $v); $cols = ['date', 'number', 'service', 'place', 'provider', 'person', 'reference', 'total', 'paid', 'off', 'left']; @endphp
<header class="mb-4 flex items-start justify-between gap-4 border-b border-gray-300 pb-4">
    <div><p class="text-lg font-semibold">{{ $office->name }}</p>@if ($office->bin)<p class="text-sm">BIN {{ $office->bin }}</p>@endif<p class="text-sm text-gray-600">{{ __('service_offices.kinds.'.$office->kind) }}</p></div>
    <div class="text-right"><p class="text-lg font-semibold">{{ $t('paper') }}</p><p>{{ OfficeBills::month($ask['month']) }}</p><p class="text-xs text-gray-500">{{ $t('made', ['date' => W::time(now())]) }}</p></div>
</header>
<table class="w-full text-xs">
    <thead><tr class="border-b border-gray-300 text-left">@foreach ($cols as $c)<th @class(['py-1 pr-2', 'text-right' => in_array($c, ['total', 'paid', 'off', 'left'], true)])>{{ $t('columns.'.$c) }}</th>@endforeach</tr></thead>
    <tbody>
        @foreach ($rows as $bill)
            <tr class="border-b border-gray-100 align-top"><td class="whitespace-nowrap py-1 pr-2">{{ Display::date($bill->issued_at->copy()->timezone('Asia/Dhaka')) }}</td><td class="py-1 pr-2">{{ Display::digits($bill->number) }}</td><td class="py-1 pr-2">{{ $bill->booking->words() }}</td><td class="py-1 pr-2">{{ $bill->booking->officePlace?->label }}</td><td class="py-1 pr-2">{{ $bill->provider_name }}</td><td class="py-1 pr-2">{{ $bill->booking->officeAsker?->name }}</td><td class="py-1 pr-2">{{ $bill->booking->office_reference }}</td>
                @foreach ([$bill->total_paisa, $bill->paid_paisa, $bill->let_off_paisa, $bill->left()] as $sum)<td class="whitespace-nowrap py-1 pl-2 text-right">{{ Money::show($sum) }}</td>@endforeach</tr>
        @endforeach
    </tbody>
    <tfoot><tr class="border-t border-gray-400 font-semibold"><td colspan="7" class="py-2">{{ $t('sum') }}</td>@foreach ([$total, $paid, $off, $left] as $sum)<td class="whitespace-nowrap py-2 pl-2 text-right">{{ Money::show($sum) }}</td>@endforeach</tr></tfoot>
</table>
<h2 class="mb-1 mt-5 text-sm font-semibold">{{ $t('by_provider') }}</h2>
<ul class="text-sm">@foreach ($providers as $g)<li class="flex justify-between gap-3 border-t border-gray-100 py-1"><span>{{ $g['name'] }}</span><span class="whitespace-nowrap">{{ Money::show($g['total']) }}@if ($g['left'] > 0) ({{ $t('left', ['amount' => Money::show($g['left'])]) }})@endif</span></li>@endforeach</ul>
<p class="mt-6 border-t border-gray-200 pt-3 text-xs text-gray-500">{{ $t('paper_note') }}</p>
