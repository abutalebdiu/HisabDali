{{-- M54.04 Money the members gave and got back in a month. Needs $vouchers, $gave, $may, $closed, $hand (null = not to see) and the month. Added by hand (batch 33). --}}
@php use App\Modules\Ledger\Support\Money; use App\Support\Access\Access; use App\Support\Display; $w = fn (string $k, array $v = []) => __('mess_money.money.'.$k, $v); @endphp
<x-layouts.panel :title="$w('title')">
    <h1 class="mb-1 text-xl font-semibold sm:text-2xl">{{ $w('title') }}</h1><p class="mb-3 text-sm text-gray-600">{{ $w('intro') }}</p>
    <div class="mb-4 grid max-w-2xl grid-cols-2 gap-3">@allowed('home.mess.cost.record')<a href="{{ route('panel.mess_money.give') }}" class="btn-primary justify-center !py-4 text-base">{{ $w('give') }}</a>@endallowed @allowed('home.mess.account.manage')<a href="{{ route('panel.mess_money.back') }}" class="btn-secondary justify-center !py-4 text-base">{{ $w('back') }}</a>@endallowed</div>
    @include('mess_money::partials.nav', ['at' => 'money'])
    @if ($hand !== null)<p class="mb-3">{{ $w('in_hand') }}: <strong>{{ Money::signed($hand) }}</strong></p>@endif
    @include('mess_money::partials.months', ['route' => 'panel.mess_money.index'])
    <section class="card mb-4 max-w-2xl"><h2 class="font-semibold">{{ $w('given') }}</h2>
        @if ($gave->isEmpty())<p class="mt-1 text-gray-600">{{ $w('given_none') }}</p>@endif
        <ul class="mt-1 divide-y divide-gray-100">@foreach ($gave as $g)<li class="flex justify-between gap-3 py-2"><span>{{ $g['name'] }}@if ($g['own_cost'] > 0)<span class="block text-xs text-gray-600">{{ $w('own_cost') }}: {{ Money::show($g['own_cost']) }}</span>@endif</span><span class="font-semibold">{{ Money::show($g['given'] + $g['own_cost']) }}</span></li>@endforeach</ul></section>
    @if ($vouchers->isNotEmpty())
        <section class="card max-w-2xl"><h2 class="font-semibold">{{ $w('list') }}</h2>
            <ul class="mt-1 divide-y divide-gray-100">@foreach ($vouchers as $v)
                <li class="py-2"><span class="flex justify-between gap-3"><span class="font-medium">{{ $v->party?->name }}</span><span class="font-semibold">{{ Money::show((int) $v->total_paisa) }}</span></span>
                    <span class="block text-sm text-gray-600">{{ Display::date($v->voucher_date) }} · {{ $w('kinds.'.$v->voucher_type) }}@if ($v->notes) · {{ $v->notes }}@endif</span>
                    @if (in_array($v->voucher_type, ['mess_give', 'mess_back'], true))<span class="flex gap-4 text-sm"><a class="btn-link !px-0" href="{{ route('panel.mess_money.receipt', $v) }}" target="_blank" rel="noopener">{{ $w('receipt') }}</a>@if (! $closed && in_array($v->getKey(), $may, true))<a class="btn-link !px-0" href="{{ route('panel.mess_money.edit', $v) }}">{{ $w('fix') }}</a>@endif</span>@endif</li>
            @endforeach</ul></section>
    @endif
</x-layouts.panel>
