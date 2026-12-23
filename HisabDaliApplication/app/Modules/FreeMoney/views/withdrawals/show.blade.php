{{-- M47.03 One withdrawal (/panel/free_wallets/withdrawals/{withdrawal}): what left, what came, the bank's paper. Needs $row, $foreign, $today, $last. Added by hand (batch 29). --}}
@php
    use App\Modules\FreeMoney\Support\Withdrawals; use App\Modules\FreeProjects\Support\Fx; use App\Modules\Ledger\Support\Money; use App\Support\Access\Access; use App\Support\Display;
    $manage = Access::allows('service.freelance.money.manage'); $money = $row->wallet->currency; $toAccount = $row->account_id !== null; $came = $row->state === 'arrived';
@endphp
<x-layouts.panel :title="__('free_money.withdraw.list')">
    <p class="mb-2 text-sm"><a href="{{ route('panel.free_wallets.withdrawals') }}" class="btn-link !px-0">← {{ __('free_money.withdraw.list') }}</a></p>
    <div class="mb-4 flex flex-wrap items-start justify-between gap-3"><h1 class="text-xl font-semibold sm:text-2xl"><a href="{{ route('panel.free_wallets.show', $row->wallet) }}" class="hover:underline">{{ $row->wallet->label() }}</a> → {{ $row->toLabel() }}</h1><span @class(['rounded-full px-3 py-1 text-sm', 'bg-amber-100 text-amber-900' => $row->state === 'way', 'bg-emerald-100 text-emerald-900' => $came, 'bg-gray-100 text-gray-700' => $row->state === 'cancelled'])>{{ __('free_money.states.'.$row->state) }}</span></div>
    @error('form')<p class="error mb-3" role="alert">{{ $message }}</p>@enderror
    <section class="card mb-4"><dl class="grid grid-cols-2 gap-3 text-sm sm:grid-cols-4">
        <div><dt class="text-gray-600">{{ __('free_money.withdraw.left') }}, {{ Display::date($row->left_on) }}</dt><dd class="text-lg font-semibold tabular-nums">{{ Fx::showFull($row->minor, $money) }}</dd></div>
        @if ($row->fee_minor > 0)<div><dt class="text-gray-600">{{ __('free_money.withdraw.fee') }}</dt><dd class="tabular-nums">{{ Fx::show($row->fee_minor, $money) }}</dd></div><div><dt class="text-gray-600">{{ __('free_money.withdraw.sent') }}</dt><dd class="tabular-nums">{{ Fx::show($row->sentMinor(), $money) }}</dd></div>@endif
        @if ($row->came_on)<div><dt class="text-gray-600">{{ __('free_money.withdraw.got') }}, {{ Display::date($row->came_on) }}</dt><dd class="text-lg font-semibold tabular-nums">{{ $toAccount ? Money::show($row->got_paisa) : Fx::showFull($row->sentMinor(), $money) }}</dd></div>
            @if ($toAccount)@foreach (['fee' => $row->fee_paisa, 'tax' => $row->tax_paisa] as $k => $sum)@if ($sum > 0)<div><dt class="text-gray-600">{{ __('free_money.withdraw.'.$k) }}</dt><dd class="tabular-nums">{{ Money::show($sum) }}</dd></div>@endif @endforeach
                @if ($foreign && $came)<div><dt class="text-gray-600">{{ __('free_money.withdraw.rate') }}</dt><dd class="tabular-nums">{{ Fx::showRate((string) Withdrawals::rate($row), $money) }}</dd></div>@endif
                <div><dt class="text-gray-600">{{ __('free_money.withdraw.booked') }}</dt><dd class="tabular-nums">{{ Money::show($row->booked_paisa) }}</dd></div>@endif @endif
        @foreach (['reference', 'note'] as $f)@if ($row->{$f})<div><dt class="text-gray-600">{{ __('free_money.fields.'.$f) }}</dt><dd>{{ $row->{$f} }}</dd></div>@endif @endforeach
    </dl>
        <p class="mt-3 text-xs text-gray-600">{{ __('free_money.withdraw.by', ['name' => $row->creator?->name ?? '—']) }}@if ($row->voucher) · <a href="{{ route('panel.vouchers.show', $row->voucher_id) }}" class="underline">{{ __('free_money.withdraw.voucher') }} {{ Display::digits($row->voucher->number) }}</a>@endif</p></section>

    @if ($manage && $row->state === 'way')
        <form method="POST" action="{{ route('panel.free_wallets.withdrawals.arrive', $row) }}" class="card mb-4" novalidate>@csrf<h2 class="mb-2 font-semibold">{{ __('free_money.withdraw.arrive') }}</h2>
            <div class="mb-3 max-w-sm"><x-form.number name="fee" :label="__('free_money.fields.fee').' ('.$money.')'" :value="$row->fee_minor > 0 ? Fx::plain($row->fee_minor) : null" :help="__('free_money.withdraw.fee_help')" /></div>
            @include('free_money::partials.arrival', ['money' => $toAccount])
            <button type="submit" class="btn-primary mt-3 w-full sm:w-auto">{{ __('free_money.withdraw.save') }}</button></form>
    @endif
    @if ($came && $toAccount && $foreign)
        <section class="card mb-4"><h2 class="font-semibold">{{ __('free_money.withdraw.papers') }}</h2><p @class(['text-sm', 'text-amber-800' => ! $row->paper_on])>{{ __('free_money.withdraw.'.($row->paper_on ? 'paper_got' : 'paper_missing')) }}@if ($row->certificate_no): {{ $row->certificate_no }}@endif @if ($row->paper_on) · {{ Display::date($row->paper_on) }}@endif</p>
            @if ($manage)<form method="POST" action="{{ route('panel.free_wallets.withdrawals.papers', $row) }}" class="mt-3 grid gap-3 sm:grid-cols-3" novalidate>@csrf @method('PUT')<x-form.text name="certificate_no" :label="__('free_money.fields.certificate_no')" :value="$row->certificate_no" maxlength="80" /><x-form.date name="paper_on" :label="__('free_money.fields.paper_on')" :value="$row->paper_on?->toDateString()" :max="$today" /><x-form.text name="reference" :label="__('free_money.fields.reference')" :value="$row->reference" maxlength="80" /><div><button type="submit" class="btn-secondary">{{ __('ui.save') }}</button></div></form>@endif</section>
    @endif
    @if ($manage && $row->state !== 'cancelled')@include('free_money::partials.take_back', ['action' => route('panel.free_wallets.withdrawals.cancel', $row), 'title' => __('free_money.withdraw.'.($came ? 'take_back' : 'cancel_way')), 'help' => __('free_money.withdraw.'.($came ? 'take_back_help' : 'cancel_way_help'))])@endif
</x-layouts.panel>
