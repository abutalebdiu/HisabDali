{{-- M61.01 One purchase of paddy: weight, what was taken off, the money, words for the farmer, taking it back. Needs $buy, $v, $sums, $mended, $money, $words, $mayUndo. Added by hand (batch 37). --}}
@php
    use App\Modules\Ledger\Support\Money; use App\Modules\MillRuns\Support\Kilos; use App\Support\Access\Access; use App\Support\Display;
    $m = $buy->maund(); $due = (int) $v->total_paisa - (int) $v->paid_paisa;
@endphp
<x-layouts.panel :title="__('paddy_buys.one')">
    <a href="{{ route('panel.paddy_buys.index') }}" class="btn-link !px-0">← {{ __('paddy_buys.title') }}</a>
    <h1 class="mt-1 text-xl font-semibold sm:text-2xl">{{ $v->party?->name ?? __('paddy_buys.no_party') }}</h1>
    <p class="mb-4 text-sm text-gray-600">{{ implode(' · ', [Display::date($v->voucher_date), $buy->item->name, Display::digits((string) $v->number)]) }}</p>
    @if (! $v->isPosted())
        <p class="card mb-4 max-w-3xl text-sm text-red-700" role="status">{{ __('paddy_buys.undone_why', ['reason' => $v->reversal_reason]) }} @if ($mended && $money)<a class="underline" href="{{ route('panel.purchases.show', $mended) }}">{{ __('paddy_buys.mended', ['number' => Display::digits((string) $mended->number)]) }}</a>@endif</p>
    @endif
    <dl class="card mb-4 max-w-3xl divide-y divide-gray-100 text-sm">
        @foreach (array_filter([
            'sacks' => $buy->sacks ? Display::number($buy->sacks) : null, 'gross' => Kilos::text($buy->gross(), $m), 'off' => $buy->off() > 0 ? Kilos::kg($buy->off()).($buy->off_per_maund ? ' ('.__('paddy_buys.off_each', ['kg' => Display::quantity($buy->off_per_maund)]).')' : '') : null, 'net' => Kilos::text($buy->net(), $m).' = '.Kilos::kg($buy->net()),
            'moisture' => $buy->moisture ? Kilos::pctText((float) $buy->moisture) : null,
        ]) as $k => $word)<div @class(['flex justify-between gap-3 py-2', 'font-semibold' => $k === 'net'])><dt>{{ __('paddy_buys.show.'.$k) }}</dt><dd class="text-right">{{ $word }}</dd></div>@endforeach
    </dl>
    @if ($money)
        <dl class="card mb-4 max-w-3xl divide-y divide-gray-100 text-sm">
            @foreach (array_filter(['maund_price' => (int) $buy->maund_price_paisa, 'total' => (int) $v->total_paisa, 'paid' => (int) $v->paid_paisa, 'due' => $due, 'charges' => $sums['charges']]) as $k => $paisa)<div @class(['flex justify-between gap-3 py-2', 'font-semibold' => $k === 'total', 'text-amber-800' => $k === 'due'])><dt>{{ __('paddy_buys.show.'.$k) }}</dt><dd>{{ Money::show($paisa) }}</dd></div>@endforeach
            <div class="flex justify-between gap-3 py-2"><dt>{{ __('paddy_buys.show.stock_price') }}</dt><dd>{{ Money::show(Kilos::price($sums['price'] + $sums['charges'], $buy->net(), $m)) }}</dd></div>
        </dl>
        <p class="mb-4 flex flex-wrap gap-2"><a class="btn-secondary" href="{{ route('panel.paddy_buys.slip', $buy) }}">{{ __('paddy_buys.slip_print') }}</a><a class="btn-link" href="{{ route('panel.purchases.show', $v) }}">{{ __('paddy_buys.common_page') }}</a>
            @if ($v->isPosted() && $v->party_id && $due > 0 && Access::allows('core.purchase.supplier_payment.create') && Route::has('panel.supplier_payments.create'))<a class="btn-link" href="{{ route('panel.supplier_payments.create', ['purchase' => $v->getKey()]) }}">{{ __('paddy_buys.pay_more') }}</a>@endif</p>
        @if ($v->isPosted())<div class="card mb-4 max-w-3xl">@include('coop_savings::partials.copy', ['text' => $words, 'id' => 'paddy-words'])</div>@endif
    @endif
    @if ($v->notes)<p class="card mb-4 max-w-3xl text-sm text-gray-700">{{ $v->notes }}</p>@endif
    @if ($mayUndo)
        <details class="card max-w-3xl" @error('reason') open @enderror><summary class="cursor-pointer font-medium text-red-700">{{ __('paddy_buys.undo') }}</summary>
            <form method="POST" action="{{ route('panel.paddy_buys.undo', $buy) }}" class="mt-3 space-y-3" novalidate>@csrf<x-form.textarea name="reason" :label="__('mill_runs.fields.reason')" required maxlength="200" :help="__('paddy_buys.help.undo')" /><button type="submit" class="btn-danger">{{ __('paddy_buys.undo') }}</button></form></details>
    @endif
</x-layouts.panel>
