{{-- M81.16 One receipt for several bills of an office. Needs $office and $payment (shares.bill.booking). Added by hand (batch 48). --}}
@php use App\Modules\Ledger\Support\Money; use App\Modules\ServiceBookings\Support\BookingWords as W; use App\Support\Display; $t = fn (string $k, array $v = []) => __('service_offices.receipt.'.$k, $v); @endphp
<header class="mb-4 flex items-start justify-between gap-4 border-b border-gray-300 pb-4"><p class="text-lg font-semibold">{{ $payment->provider_name }}</p><div class="text-right"><p class="text-lg font-semibold">{{ $t('title') }}</p><p class="font-mono">{{ $payment->number }}</p></div></header>
@if ($payment->undone_at)<p class="mb-4 rounded-lg bg-amber-50 px-4 py-3 text-sm text-amber-900">{{ $t('undone', ['why' => $payment->undone_why]) }}</p>@endif
<dl class="grid grid-cols-[8rem_1fr] gap-x-4 gap-y-1 text-sm">
    <dt class="text-gray-500">{{ $t('from') }}</dt><dd>{{ $office->name }}@if ($office->bin), BIN {{ $office->bin }}@endif</dd>
    <dt class="text-gray-500">{{ $t('to') }}</dt><dd>{{ $payment->provider_name }}</dd>
    <dt class="text-gray-500">{{ $t('when') }}</dt><dd>{{ W::time($payment->taken_at) }}</dd>
    <dt class="text-gray-500">{{ __('service_offices.fields.method') }}</dt><dd>{{ __('service_bill.methods.'.$payment->method) }}@if ($payment->reference), {{ $payment->reference }}@endif</dd>
</dl>
<p @class(['mt-4 text-2xl font-bold', 'text-gray-400 line-through' => $payment->undone_at])>{{ Money::show($payment->amount_paisa) }}</p>
<h2 class="mb-1 mt-5 text-sm font-semibold">{{ $t('shares') }}</h2>
<ul class="text-sm">@foreach ($payment->shares as $share)<li class="flex justify-between gap-3 border-t border-gray-100 py-1"><span>{{ Display::digits($share->bill->number) }} · {{ $share->bill->booking->words() }}</span><span class="whitespace-nowrap">{{ Money::show($share->amount_paisa) }}</span></li>@endforeach</ul>
