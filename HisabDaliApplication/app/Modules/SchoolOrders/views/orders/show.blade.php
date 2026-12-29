{{-- M66.03 One order: sums, goods class by class with what went out and what is billed, challans and bills. Needs $order, $school, $of, $classes, $have, $challans, $advance, $today, $mayManage, $mayDeliver, $mayBill. Written by hand (batch 39). --}}
@php
    use App\Modules\CoreReports\Support\Fmt; use App\Modules\Ledger\Support\Money; use App\Support\Access\Access; use App\Support\Display;
    $all = array_merge(...array_map(fn ($c) => array_values($c['lines']), $classes) ?: [[]]);
    $toDeliver = in_array($of['state'], ['new', 'part'], true);
    $toBill = collect($all)->contains(fn ($l) => $l['billed'] < $l['delivered']);
    $rest = ! $order->isCancelled() && $order->ended_on === null && collect($all)->contains(fn ($l) => $l['billed'] < $l['ordered']);
    $untouched = $of['bills'] === [] && $of['out'] === 0 && ! $order->isCancelled();
    $q = $order->quotation;
@endphp
<x-layouts.panel :title="$order->number()">
    <a href="{{ route('panel.school_orders.index') }}" class="btn-link !px-0">← {{ __('school_orders.title') }}</a>
    <h1 class="mt-1 text-xl font-semibold sm:text-2xl">{{ $order->number() }}</h1>
    <p class="text-gray-700"><a href="{{ route('panel.schools.show', $school->id) }}" class="underline decoration-gray-300">{{ $school->label() }}</a> · {{ Display::digits((string) $order->year) }} · {{ $order->needed_by ? __('school_orders.index.needed', ['day' => Display::date($order->needed_by)]) : __('school_orders.index.no_day') }}</p>
    <p class="mb-3 mt-1 space-x-1">@include('school_orders::partials.state')</p>
    @if ($order->isCancelled() && $q->status_reason)<p class="mb-3 text-sm text-gray-700">{{ __('school_orders.order.cancelled_word', ['word' => $q->status_reason]) }}</p>@endif
    @if ($order->ended_on)<p class="mb-3 text-sm text-gray-700">{{ __('school_orders.order.ended_on', ['day' => Display::date($order->ended_on), 'word' => $order->ended_word]) }}</p>@endif
    <dl class="card mb-4 grid grid-cols-2 gap-3 text-sm sm:grid-cols-4">@foreach (['ordered', 'billed', 'back', 'paid', 'owed'] as $k)@continue ($k === 'back' && $of['back'] === 0)<div><dt class="text-gray-600">{{ __('school_orders.order.sums.'.$k) }}</dt><dd class="text-lg font-semibold">{{ Money::show($of[$k]) }}</dd></div>@endforeach</dl>
    @if ($of['free'] > 0)<p class="mb-3 text-sm">{{ __('school_orders.free.there', ['sum' => Money::show($of['free'])]) }} <a href="{{ route('panel.schools.show', $school->id) }}#free" class="text-emerald-700 underline print:hidden">{{ __('school_orders.free.see') }}</a></p>@endif
    @if ($advance > 0)<p class="mb-3 text-sm">{{ __('school_orders.order.advance', ['sum' => Money::show($advance)]) }}</p>@endif
    @error('status')<p class="error mb-3">{{ $message }}</p>@enderror
    <div class="mb-4 flex flex-wrap gap-2 print:hidden">
        @if ($toDeliver && $mayDeliver)<a href="{{ route('panel.school_orders.deliver', $order->id) }}" class="btn-primary !py-3">{{ __('school_orders.order.deliver') }}</a>@endif
        @if ($toBill && $mayBill)<a href="{{ route('panel.school_orders.bill', $order->id) }}" class="{{ $toDeliver ? 'btn-secondary' : 'btn-primary' }} !py-3">{{ __('school_orders.order.bill') }}</a>@elseif ($rest && $mayBill)<a href="{{ route('panel.school_orders.bill', ['order' => $order->id, 'all' => 1]) }}" class="btn-secondary !py-3">{{ __('school_orders.order.bill_all') }}</a>@endif
        @if ($toDeliver)<a href="{{ route('panel.school_orders.to_buy', ['order' => $order->id]) }}" class="btn-secondary !py-3">{{ __('school_orders.order.buy') }}</a>@endif
        @if (Access::allows('core.sales.quotation.view'))<a href="{{ route('panel.quotations.show', $order->quotation_id) }}" class="btn-link">{{ __('school_orders.order.paper') }}</a>@endif
    </div>
    @foreach ($classes as $c)
        <section class="card mb-3"><h2 class="font-semibold">{{ $c['name'] }}@if ($c['pupils']) · {{ __('school_orders.order.pupils', ['n' => Display::number($c['pupils'])]) }}@endif</h2>
            <ul class="divide-y divide-gray-100 text-sm">@foreach ($c['lines'] as $l)<li class="flex justify-between gap-3 py-2.5"><span class="min-w-0"><span class="font-medium">{{ $l['name'] }}</span><span class="block text-xs text-gray-600">{{ __('school_orders.order.line', ['ordered' => Fmt::qty($l['ordered']), 'delivered' => Fmt::qty($l['delivered']), 'billed' => Fmt::qty($l['billed'])]) }}</span>@if ($toDeliver && $l['ordered'] > $l['delivered'])<span class="block text-xs {{ ($have[$l['item_id']] ?? 0) < $l['ordered'] - $l['billed'] ? 'text-amber-800' : 'text-gray-600' }}">{{ __('school_orders.order.have', ['have' => Fmt::qty($have[$l['item_id']] ?? 0), 'need' => Fmt::qty($l['ordered'] - $l['billed'])]) }}</span>@endif</span><span class="shrink-0 text-right">{{ Money::show($l['sum']) }}<span class="block text-xs text-gray-600">{{ Money::show((int) $l['line']->rate_paisa) }}</span></span></li>@endforeach</ul></section>
    @endforeach
    @if ($q->notes)<p class="mb-3 text-sm text-gray-700">{{ $q->notes }}</p>@endif
    <div class="mb-4 grid gap-4 sm:grid-cols-2">
        <section class="card"><h2 class="font-semibold">{{ __('school_orders.order.challans') }}</h2><ul class="divide-y divide-gray-100 text-sm">@forelse ($challans as $ch)<li class="flex justify-between gap-2 py-2">@allowed('core.sales.challan.view')<a href="{{ route('panel.challans.show', $ch->id) }}" class="underline decoration-gray-300">{{ $ch->number }}</a>@else<span>{{ $ch->number }}</span>@endallowed<span class="text-gray-600">{{ Display::date($ch->challan_date) }} · {{ __('challans.options.status.'.$ch->status) }}</span></li>@empty<li class="py-2 text-gray-600">—</li>@endforelse</ul></section>
        <section class="card"><h2 class="font-semibold">{{ __('school_orders.order.bills') }}</h2><ul class="divide-y divide-gray-100 text-sm">@forelse ($of['bills'] as $r)<li class="flex justify-between gap-2 py-2"><span>@allowed('core.sales.sale.view')<a href="{{ route('panel.sales.show', $r['id']) }}" class="underline decoration-gray-300">{{ $r['number'] }}</a>@else<span>{{ $r['number'] }}</span>@endallowed<span class="block text-xs text-gray-600">{{ Display::date(\Carbon\CarbonImmutable::parse($r['day'])) }}</span></span><span class="text-right">{{ Money::show($r['total']) }}@if ($r['open'] > 0)<span class="block text-xs text-amber-700">{{ __('school_orders.school.owes') }} {{ Money::show($r['open']) }}</span>@endif</span></li>@empty<li class="py-2 text-gray-600">—</li>@endforelse</ul></section>
    </div>
    @if ($mayManage && ! $order->isCancelled())
        <details class="card mb-3 max-w-2xl print:hidden" @if ($errors->hasAny(['needed_by', 'year'])) open @endif><summary class="cursor-pointer font-medium">{{ __('school_orders.order.change') }}</summary><form method="POST" action="{{ route('panel.school_orders.update', $order->id) }}" class="mt-3 grid items-end gap-3 sm:grid-cols-3" novalidate>@csrf @method('PUT')<x-form.date name="needed_by" :label="__('school_orders.fields.needed_by')" :value="$order->needed_by?->toDateString()" /><x-form.number name="year" :label="__('school_orders.fields.year')" :value="Display::digits((string) $order->year)" :decimals="0" required /><button type="submit" class="btn-secondary justify-center">{{ __('ui.save') }}</button></form></details>
        @if ($untouched)<p class="card mb-3 max-w-2xl print:hidden"><a href="{{ route('panel.school_orders.create', ['from' => $order->id]) }}" class="font-medium text-emerald-700 underline">{{ __('school_orders.order.anew') }}</a><span class="block text-sm text-gray-600">{{ __('school_orders.order.anew_help') }}</span></p>@endif
        @if ($order->ended_on)
            <form method="POST" action="{{ route('panel.school_orders.resume', $order->id) }}" class="mb-3 print:hidden">@csrf<button type="submit" class="btn-secondary">{{ __('school_orders.order.resume') }}</button></form>
        @elseif ($toDeliver && ! $untouched)
            <details class="card mb-3 max-w-2xl print:hidden"><summary class="cursor-pointer font-medium">{{ __('school_orders.order.end') }}</summary><form method="POST" action="{{ route('panel.school_orders.end', $order->id) }}" class="mt-3 space-y-2" novalidate>@csrf<p class="text-sm text-gray-600">{{ __('school_orders.order.end_help') }}</p><x-form.text name="word" id="end_word" :label="__('school_orders.fields.word')" maxlength="200" required /><button type="submit" class="btn-secondary">{{ __('school_orders.order.end') }}</button></form></details>
        @endif
        <details class="card max-w-2xl print:hidden"><summary class="cursor-pointer font-medium text-red-700">{{ __('school_orders.order.cancel') }}</summary><form method="POST" action="{{ route('panel.school_orders.cancel', $order->id) }}" class="mt-3 space-y-2" novalidate>@csrf<p class="text-sm text-gray-600">{{ __('school_orders.order.cancel_help') }}</p><x-form.text name="word" id="cancel_word" :label="__('school_orders.fields.word')" maxlength="200" required /><button type="submit" class="btn-secondary">{{ __('school_orders.order.cancel') }}</button></form></details>
    @endif
</x-layouts.panel>
