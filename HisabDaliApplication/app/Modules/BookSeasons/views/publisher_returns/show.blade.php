{{-- M66.04 One return: what went back, its papers, the packing list, taking it back. Needs $return (filled), $mayUndo. Written by hand (batch 40). --}}
@php use App\Modules\Ledger\Support\Money; use App\Support\Access\Access; use App\Support\Display; $sums = Access::allows('core.purchase.purchase.view'); $state = $return->state(); @endphp
<x-layouts.panel :title="__('publisher_returns.to', ['name' => $return->party?->name])">
    <a href="{{ route('panel.publisher_returns.index') }}" class="btn-link !px-0">← {{ __('publisher_returns.title') }}</a>
    <div class="mb-3 mt-1 flex flex-wrap items-center justify-between gap-3"><div><h1 class="text-xl font-semibold">{{ __('publisher_returns.to', ['name' => $return->party?->name]) }}</h1><p class="text-sm text-gray-600">{{ Display::date($return->returned_on) }}@if ($return->note) · {{ $return->note }}@endif</p></div>@if ($state !== 'undone')<a href="{{ route('panel.publisher_returns.slip', $return) }}" class="btn-secondary">{{ __('publisher_returns.slip.button') }}</a>@endif</div>
    @if ($state !== 'stands')<p class="card mb-3 max-w-2xl text-amber-900">{{ __('publisher_returns.state_words.'.$state) }}</p>@endif
    @if ($sums && $state !== 'undone')<p class="mb-3 text-lg font-semibold">{{ __('publisher_returns.worth', ['sum' => Money::show($return->value())]) }}</p>@endif
    @foreach ($return->vouchers as $v)
        <section @class(['card mb-3 max-w-2xl', 'opacity-60' => ! $v->isPosted()])>
            <div class="flex flex-wrap justify-between gap-2 text-sm"><h2 class="font-semibold">{{ __('publisher_returns.from', ['number' => $v->ref?->number, 'day' => $v->ref ? Display::date($v->ref->voucher_date) : '']) }}</h2>@if ($sums)<a href="{{ route('panel.purchases.return_show', $v) }}" class="text-emerald-700 underline">{{ $v->number }}</a>@else<span>{{ $v->number }}</span>@endif</div>
            @unless ($v->isPosted())<p class="text-sm text-amber-800">{{ __('publisher_returns.states.undone') }}</p>@endunless
            <ul class="divide-y divide-gray-100 text-sm">@foreach ($v->lines as $l)<li class="flex justify-between gap-3 py-2"><span>{{ $l->item?->name }}</span><span class="shrink-0 text-right">{{ Display::quantity($l->qty_base) }} {{ $l->item?->unitSymbol() }}@if ($sums)<span class="block text-xs text-gray-600">{{ Money::show($l->netPaisa()) }}</span>@endif</span></li>@endforeach</ul>
        </section>
    @endforeach
    @if ($mayUndo && $state !== 'undone')
        <details class="card max-w-2xl" @if ($errors->has('reason')) open @endif><summary class="cursor-pointer font-medium text-red-700">{{ __('publisher_returns.undo') }}</summary><form method="POST" action="{{ route('panel.publisher_returns.undo', $return) }}" class="mt-3 space-y-3" novalidate>@csrf<p class="text-sm text-gray-600">{{ __('publisher_returns.undo_help') }}</p><x-form.text name="reason" :label="__('publisher_returns.fields.reason')" maxlength="200" required /><button type="submit" class="btn-danger">{{ __('publisher_returns.undo') }}</button></form></details>
    @endif
</x-layouts.panel>
