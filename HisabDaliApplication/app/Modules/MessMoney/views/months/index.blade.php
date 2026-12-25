{{-- M54.05 Months to finish and those that are finished. Needs $waiting, $closed, $today. Added by hand (batch 33). --}}
@php use App\Modules\Ledger\Support\Money; use App\Modules\MessMoney\Support\Months; use App\Support\Display; $w = fn (string $k, array $v = []) => __('mess_money.months.'.$k, $v); @endphp
<x-layouts.panel :title="$w('title')">
    <h1 class="mb-1 text-xl font-semibold sm:text-2xl">{{ $w('title') }}</h1><p class="mb-3 max-w-2xl text-sm text-gray-600">{{ $w('intro') }}</p>
    @include('mess_money::partials.nav', ['at' => 'months'])
    <section class="card mb-4 max-w-2xl"><h2 class="font-semibold">{{ $w('waiting') }}</h2>
        @if ($waiting === [])<p class="mt-1 text-gray-600">{{ $w('nothing') }}</p>@endif
        <ul class="divide-y divide-gray-100">@foreach ($waiting as $m)<li class="flex items-center justify-between gap-3 py-2"><span>{{ Months::label($m) }}@if ($m === substr($today, 0, 7)) <span class="text-sm text-gray-600">({{ __('mess_money.running') }})</span>@endif</span><a class="{{ $loop->first ? 'btn-primary' : 'btn-secondary' }}" href="{{ route('panel.mess_months.show', $m) }}">{{ $m === substr($today, 0, 7) ? __('mess_money.rate.see') : $w('close') }}</a></li>@endforeach</ul></section>
    <section class="card max-w-2xl"><h2 class="font-semibold">{{ $w('done') }}</h2>
        @if ($closed->isEmpty())<p class="mt-1 text-gray-600">{{ $w('none') }}</p>@endif
        <ul class="divide-y divide-gray-100">@foreach ($closed as $row)<li><a class="flex justify-between gap-3 py-2 hover:bg-gray-50" href="{{ route('panel.mess_months.show', trim($row->month)) }}"><span class="font-medium text-emerald-800">{{ Months::label(trim($row->month)) }}<span class="block text-xs font-normal text-gray-600">{{ __('mess_money.closed_mark', ['day' => Display::date($row->closed_at->timezone('Asia/Dhaka'))]) }}</span></span><span class="text-right text-sm">{{ Money::signed((int) $row->figures['total']) }}@if ($row->figures['rate_paisa'] !== null)<span class="block text-xs text-gray-600">{{ __('mess_money.rate.rate') }} {{ Money::signed((int) $row->figures['rate_paisa']) }}</span>@endif</span></a></li>@endforeach</ul></section>
</x-layouts.panel>
