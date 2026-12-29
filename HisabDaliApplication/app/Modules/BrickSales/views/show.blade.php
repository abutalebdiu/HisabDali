{{-- M72.04 One truck of bricks: classes, sum, money, truck, papers; returns and taking back are the common pages. Needs $sale, $v (its voucher), $lines, $others, $covered, $open, $owes, $returns, $mayTake, $mayReturn. Added by hand (batch 43). --}}
@php use App\Modules\Ledger\Support\Money; use App\Support\Display; $posted = $v->isPosted(); @endphp
<x-layouts.panel :title="__('brick_sales.one')">
    <a href="{{ route('panel.brick_sales.index') }}" class="btn-link !px-0">← {{ __('brick_sales.title') }}</a>
    <h1 class="mt-1 text-xl font-semibold sm:text-2xl">{{ $v->party?->name ?? __('brick_sales.cash_buyer') }}</h1>
    <p class="mb-3 text-sm text-gray-600">{{ implode(' · ', array_filter([Display::date($v->voucher_date), Display::digits($v->number), $v->creator ? __('brick_seasons.by', ['name' => $v->creator->name]) : null])) }}</p>
    @unless ($posted)<p class="card mb-3 max-w-2xl border-red-200 bg-red-50 text-sm text-red-800" role="status">{{ __('brick_sales.taken_back') }}: {{ $v->reversal_reason }}</p>@endunless
    <section class="card mb-3 max-w-2xl text-sm">
        <ul class="divide-y divide-gray-100">@foreach ($lines as $l)<li class="flex justify-between gap-3 py-2"><span><span class="font-medium">{{ $l['name'] }}</span><span class="block text-gray-600">{{ __('brick_sales.line', ['n' => Display::quantity($l['pieces']), 'rate' => Money::show($l['rate'])]) }}</span></span><span class="shrink-0 font-semibold">{{ Money::show($l['paisa']) }}</span></li>@endforeach
            @foreach ($others as $l)<li class="flex justify-between gap-3 py-2"><span>{{ $l->description }}</span><span class="shrink-0">{{ Money::show((int) $l->amount_paisa) }}</span></li>@endforeach</ul>
        <dl class="mt-2 space-y-1 border-t border-gray-200 pt-3">
            @if ((int) $v->discount_paisa > 0)<div class="flex justify-between"><dt>{{ __('brick_sales.fields.discount') }}</dt><dd>− {{ Money::show((int) $v->discount_paisa) }}</dd></div>@endif
            <div class="flex justify-between text-base font-semibold"><dt>{{ __('brick_sales.total') }}</dt><dd>{{ Money::show((int) $v->total_paisa) }}</dd></div>
            @if ((int) $v->paid_paisa > 0)<div class="flex justify-between"><dt>{{ __('brick_sales.paid_then') }}</dt><dd>{{ Money::show((int) $v->paid_paisa) }}</dd></div>@endif
            @if ($covered > 0)<div class="flex justify-between"><dt>{{ __('brick_sales.covered') }}</dt><dd>{{ Money::show($covered) }}</dd></div>@endif
            @if ($posted)<div class="flex justify-between text-base"><dt>{{ __('brick_sales.still') }}</dt><dd class="font-semibold">{{ Money::show($open) }}</dd></div>@endif
        </dl>
        @if ($returns->isNotEmpty())<p class="mt-2 text-gray-600">{{ __('brick_sales.returned', ['numbers' => Display::digits($returns->pluck('number')->implode(', '))]) }}</p>@endif
        @if ($posted && $owes > 0)<p class="mt-2">{{ __('brick_sales.owes', ['sum' => Money::show($owes)]) }} @if ($mayTake)<a class="underline" href="{{ route('panel.collections.create', ['party' => $v->party_id]) }}">{{ __('brick_sales.take') }}</a>@endif</p>@endif
    </section>
    @if ($sale->truck || $sale->driver || $sale->place || $v->notes)<dl class="card mb-3 max-w-2xl space-y-1 text-sm">@foreach (['truck' => $sale->truck, 'driver' => $sale->driver, 'place' => $sale->place, 'words' => $v->notes] as $k => $word)@if ($word)<div class="flex justify-between gap-3"><dt class="text-gray-600">{{ __('brick_sales.fields.'.$k) }}</dt><dd class="text-right">{{ $word }}</dd></div>@endif @endforeach</dl>@endif
    <p class="mb-3 flex flex-wrap gap-2"><a class="btn-primary" href="{{ route('panel.brick_sales.slip', $sale) }}" target="_blank" rel="noopener">{{ __('brick_sales.slip.open') }}</a><a class="btn-secondary" href="{{ route('panel.sales.memo', $v) }}" target="_blank" rel="noopener">{{ __('brick_sales.memo') }}</a></p>
    @if ($posted)<p class="text-sm">@if ($mayReturn)<a class="underline" href="{{ route('panel.sale_returns.create', ['sale' => $v->id]) }}">{{ __('brick_sales.return') }}</a> · @endif<a class="underline" href="{{ route('panel.sales.show', $v) }}">{{ __('brick_sales.common') }}</a></p>@endif
</x-layouts.panel>
