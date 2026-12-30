{{-- M47.03 One wallet (/panel/free_wallets/{wallet}): what it holds and every entry. Needs what FreeWalletController::show() gives. Added by hand (batch 29). --}}
@php
    use App\Modules\FreeProjects\Support\Fx; use App\Modules\Ledger\Support\Money; use App\Support\Access\Access; use App\Support\Display;
    $manage = Access::allows('service.freelance.money.manage'); $money = $wallet->currency; $foreign = $money !== Fx::TAKA; $own = ['fee', 'bought', 'correction', 'opening'];
@endphp
<x-layouts.panel :title="$wallet->label()">
    <p class="mb-2 text-sm"><a href="{{ route('panel.free_wallets.index') }}" class="btn-link !px-0">← {{ __('free_money.title') }}</a></p>
    <div class="mb-4 flex flex-wrap items-start justify-between gap-3"><div><h1 class="text-xl font-semibold sm:text-2xl">{{ $wallet->label() }}</h1><p class="text-sm text-gray-600">{{ $wallet->kindLabel() }}@if ($wallet->usualFee() !== null) · {{ __('free_money.show.usual_fee', ['percent' => Display::digits($wallet->usualFee())]) }}@endif</p>@if ($wallet->note)<p class="text-sm text-gray-700">{{ $wallet->note }}</p>@endif</div>
        @if ($manage && $wallet->active && $balance['minor'] - $onWay > 0)<a href="{{ route('panel.free_wallets.withdraw', $wallet) }}" class="btn-primary">{{ __('free_money.show.withdraw') }}</a>@endif</div>
    @foreach (['form', 'why'] as $box)@error($box)<p class="error mb-3" role="alert">{{ $message }}</p>@enderror @endforeach
    @if (! $wallet->active)<p class="card mb-4 text-amber-800">{{ __('free_money.show.is_closed') }}</p>@endif
    <section class="card mb-4"><dl class="grid grid-cols-2 gap-3 text-sm sm:grid-cols-4">
        <div><dt class="text-gray-600">{{ __('free_money.show.holds') }}</dt><dd class="text-xl font-semibold tabular-nums">{{ Fx::show($balance['minor'], $money) }}</dd></div>
        @if ($foreign)<div><dt class="text-gray-600">{{ __('free_money.show.booked') }}</dt><dd class="font-semibold tabular-nums">{{ Money::show($balance['paisa']) }}</dd></div>
            @if ($balance['minor'] > 0)<div><dt class="text-gray-600">{{ __('free_money.show.average') }}</dt><dd class="tabular-nums">{{ Fx::showRate(Fx::rate($balance['paisa'], $balance['minor']), $money) }}</dd></div>@endif @endif
        @if ($onWay > 0)<div><dt class="text-gray-600">{{ __('free_money.index.on_way') }}</dt><dd class="tabular-nums text-amber-800">{{ Fx::show($onWay, $money) }}</dd></div>@endif
    </dl>
        @if ($manage && $wallet->active)<div class="mt-4 flex flex-wrap gap-2">@foreach (['fee', 'bought', 'correction', 'opening'] as $kind)@continue($kind === 'opening' && $hasOpening)<a href="{{ route('panel.free_wallets.write', [$wallet, $kind]) }}" class="btn-secondary !px-3 !py-1.5">{{ __('free_money.write.titles.'.$kind) }}</a>@endforeach</div>@endif
        <p class="help mt-3">{{ __('free_money.show.receive_help') }}</p></section>

    <section class="card mb-4 !p-0"><h2 class="px-4 pt-3 font-semibold">{{ __('free_money.show.moves') }}</h2>
        @if ($moves->isEmpty())<p class="px-4 py-3 text-gray-600">{{ __('free_money.show.none') }}</p>
        @else<ul class="divide-y divide-gray-100">@foreach ($moves as $move)
            <li class="px-4 py-3 text-sm"><div @class(['flex items-start justify-between gap-3', 'text-gray-500' => $move->undone_at])><span class="min-w-0"><x-book-link :voucher="$move->voucher ?? $move->voucher_id" class="font-medium hover:underline">{{ $move->kindLabel() }}</x-book-link>@if ($move->words): {{ $move->words }}@endif
                <span class="block text-xs text-gray-600">{{ Display::date($move->on_day) }} · {{ Display::digits((string) $move->voucher?->number) }}@if ($move->project) · {{ $move->project->shownTitle() }}@endif @if ($move->undone_at) · {{ __('free_money.show.reversed') }}@endif</span></span>
                <span @class(['shrink-0 text-right', 'line-through' => $move->undone_at])><span @class(['block font-semibold tabular-nums', 'text-emerald-800' => $move->minor > 0 && ! $move->undone_at])>{{ $move->minor > 0 ? '+' : '' }}{{ Fx::show($move->minor, $money) }}</span>@if ($foreign)<span class="block text-xs text-gray-600 tabular-nums">{{ Money::show(abs($move->paisa)) }}</span>@endif</span></div>
                @if ($manage && ! $move->undone_at && in_array($move->kind, $own, true))<details class="mt-1"><summary class="cursor-pointer text-xs text-red-700">{{ __('free_money.move_back.title') }}</summary>
                    <form method="POST" action="{{ route('panel.free_wallets.moves.reverse', $move) }}" class="mt-2 flex flex-wrap items-end gap-2" novalidate>@csrf<x-form.text name="why" :id="'why_'.$loop->index" :label="__('free_money.fields.why')" maxlength="200" required /><button type="submit" class="btn-danger">{{ __('free_money.move_back.title') }}</button><p class="help w-full">{{ __('free_money.move_back.help') }}</p></form></details>@endif</li>
        @endforeach</ul>@endif</section>
    {{ $moves->links() }}
    @if ($manage)
        <div class="mt-4 flex flex-wrap items-center gap-3 text-sm"><a href="{{ route('panel.free_wallets.edit', $wallet) }}" class="underline">{{ __('free_money.show.edit') }}</a>
            <form method="POST" action="{{ route('panel.free_wallets.state', $wallet) }}">@csrf<input type="hidden" name="active" value="{{ $wallet->active ? 0 : 1 }}"><button type="submit" class="btn-link">{{ __('free_money.show.'.($wallet->active ? 'close' : 'reopen')) }}</button></form>
            @if ($wallet->active)<span class="help">{{ __('free_money.show.close_help') }}</span>@endif</div>
    @endif
</x-layouts.panel>
