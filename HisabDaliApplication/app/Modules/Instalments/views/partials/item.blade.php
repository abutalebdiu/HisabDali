{{-- One instalment in the list of all: what, whose, when, how much, and the way to pay it. Needs $item (InstalmentBook::open). Added by hand (batch 21). --}}
@php
    use App\Modules\Ledger\Support\Money;
    use App\Support\Display;
    $late = $item['state'] === 'late';
@endphp
<li class="card !p-4">
    <div class="flex items-start justify-between gap-3">
        <div class="min-w-0">
            <a href="{{ $item['url'] }}" class="font-medium hover:underline">{{ $item['what'] }}</a>
            <p class="truncate text-sm text-gray-600">{{ $item['who'] }}</p>
        </div>
        <div class="shrink-0 text-right">
            <p @class(['font-semibold', 'text-red-700' => $item['pays'], 'text-emerald-700' => ! $item['pays']])>{{ Money::show($item['left']) }}</p>
            <p class="text-xs text-gray-500">{{ __($item['pays'] ? 'instalments.to_pay' : 'instalments.to_get') }}</p>
        </div>
    </div>
    <div class="mt-2 flex flex-wrap items-center justify-between gap-2">
        <p class="text-sm text-gray-700">{{ Display::date(\Carbon\CarbonImmutable::parse($item['due_on'])) }}
            <span class="text-gray-500">· {{ $item['no'] ? __('instalments.no_of', ['no' => Display::number($item['no']), 'of' => Display::number($item['of'])]) : __('instalments.last_day') }}</span></p>
        <span class="flex flex-wrap items-center gap-2 text-xs">
            <span class="rounded-full bg-gray-100 px-2 py-0.5 text-gray-700">{{ __('instalments.kinds.'.$item['kind']) }}</span>
            <span @class(['rounded-full px-2 py-0.5', 'bg-amber-100 text-amber-800' => $late, 'bg-sky-50 text-sky-700' => ! $late])>{{ __('instalments.states.'.$item['state']) }}</span>
            @if ($item['pay_url'])<a href="{{ $item['pay_url'] }}" class="btn-secondary !px-3 !py-1">{{ __($item['pays'] ? 'instalments.pay_now' : 'instalments.take_now') }}</a>@endif
        </span>
    </div>
</li>
