{{-- M82.04 One market (/panel/rest_market/{market}): what was bought, paid and owed, and taking it back. Needs $market, $mayUndo, $pay. Added by hand (batch 46). --}}
@php use App\Models\VoucherLine; use App\Modules\Ledger\Support\Money; use App\Modules\RestMarket\Support\Things; use App\Modules\Stock\Support\Num; use App\Support\Access\Access; use App\Support\Display; $main = $market->purchase ?? $market->expense; $stands = $market->stands(); $who = $main->party?->name ?? $market->seller; @endphp
<x-layouts.panel :title="__('rest_market.one')">
    <p class="mb-2 text-sm print:hidden"><a href="{{ route('panel.rest_market.index') }}" class="btn-link !px-0">← {{ __('rest_market.title') }}</a></p>
    <h1 class="text-xl font-semibold sm:text-2xl">{{ __('rest_market.one') }}, {{ Display::date($market->day) }}</h1>
    <p class="mb-3 text-sm text-gray-600">@if ($who){{ $who }} · @endif @if ($market->bought_by){{ __('rest_market.by', ['name' => $market->bought_by]) }} · @endif {{ __('rest_market.written_by', ['name' => $market->creator?->name ?? '']) }}</p>
    @unless ($stands)<p class="alert-error max-w-2xl" role="status">{{ __('rest_market.taken_back', ['name' => $main->reverser?->name ?? '', 'reason' => $main->reversal_reason]) }}</p>@endunless
    <div class="card max-w-2xl !p-0"><ul class="divide-y divide-gray-100">
        @foreach ($market->purchase?->lines->where('line_kind', VoucherLine::ITEM) ?? [] as $l)
            <li class="flex items-baseline justify-between gap-3 px-3 py-2"><span><span class="font-medium">{{ $l->description }}</span> <span class="text-gray-600">{{ Display::quantity($l->qty) }} {{ app()->getLocale() === 'en' ? $l->unit?->name_en : $l->unit?->name_bn }}</span>@if ($l->item)<span class="block text-sm text-gray-500">{{ Things::price(Things::rate($l->netPaisa(), Num::parse((string) $l->qty_base, Num::QTY)), $l->item) }}</span>@endif</span><span class="whitespace-nowrap">{{ Money::show($l->netPaisa()) }}</span></li>
        @endforeach
        @foreach ($market->expense?->lines->where('line_kind', VoucherLine::ACCOUNT) ?? [] as $l)
            <li class="flex items-baseline justify-between gap-3 px-3 py-2"><span>{{ $l->description }} <span class="block text-sm text-gray-500">{{ __('rest_market.loose.not_kept') }}</span></span><span class="whitespace-nowrap">{{ Money::show((int) $l->amount_paisa) }}</span></li>
        @endforeach
        <li class="flex justify-between gap-3 px-3 py-2 text-lg font-semibold"><span>{{ __('reports.total') }}</span><span>{{ Money::show($market->total()) }}</span></li>
        @if ($market->owed() > 0)<li class="flex justify-between gap-3 px-3 py-2"><span>{{ __('rest_market.owed_then') }}</span><span>{{ Money::show($market->owed()) }}</span></li>@endif
    </ul></div>
    @if ($market->note)<p class="mt-2 max-w-2xl text-sm text-gray-600">{{ $market->note }}</p>@endif
    <div class="mt-3 flex flex-wrap gap-2 print:hidden">
        @if ($pay && $main->party_id)<a href="{{ route('panel.supplier_payments.create', ['party' => $main->party_id]) }}" class="btn-primary">{{ __('rest_market.pay') }}</a>@endif
        @if ($market->purchase && Access::allows('core.purchase.purchase.view') && Route::has('panel.purchases.show'))<a href="{{ route('panel.purchases.show', $market->purchase_id) }}" class="btn-secondary">{{ __('rest_market.see_purchase') }}</a>@endif
        <button type="button" onclick="window.print()" class="btn-secondary">{{ __('rest_market.print') }}</button>
    </div>
    @if ($mayUndo)
        <details class="mt-4 max-w-2xl print:hidden" @if ($errors->has('reason')) open @endif><summary class="cursor-pointer text-sm text-red-700">{{ __('rest_market.undo.title') }}</summary>
            <form method="POST" action="{{ route('panel.rest_market.undo', $market) }}" class="card mt-2 space-y-3">@csrf
                <p class="text-sm text-gray-600">{{ __('rest_market.undo.help') }}</p><x-form.text name="reason" :label="__('rest_market.undo.reason')" maxlength="200" required /><button type="submit" class="btn-danger">{{ __('rest_market.undo.press') }}</button></form></details>
    @endif
</x-layouts.panel>
