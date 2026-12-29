{{-- M67.03 One order: when and where, goods with what went out, money, and what can be done next. Needs $order, $of, $lines, $have, $today, $formKey, $accounts, $cash, $mayManage, $mayHand, $mayTake, $mayOff. Written by hand (batch 40). --}}
@php
    use App\Modules\BakeOrders\Support\OrderReport; use App\Modules\CoreReports\Support\Fmt; use App\Modules\Ledger\Support\Money; use App\Support\Display;
    $going = in_array($of['state'], ['new', 'part'], true); $q = $order->quotation; $day = fn (string $d) => Fmt::date($d);
    $key = is_string(old('form_key')) ? old('form_key') : $formKey;
@endphp
<x-layouts.panel :title="$order->number()">
    <a href="{{ route('panel.bake_orders.index') }}" class="btn-link !px-0">← {{ __('bake_orders.title') }}</a>
    <h1 class="mt-1 text-xl font-semibold sm:text-2xl">{{ $order->customer() }}</h1>
    <p class="text-sm text-gray-600">{{ $order->number() }} · {{ __('bake_orders.options.occasion.'.$order->occasion) }}</p>
    <p class="mb-2 mt-1 space-x-1">@include('bake_orders::partials.state')</p>
    @error('form')<p class="error mb-3">{{ $message }}</p>@enderror @error('status')<p class="error mb-3">{{ $message }}</p>@enderror
    <section class="card mb-4 max-w-2xl"><p @class(['text-lg font-semibold', 'text-red-700' => $of['late']])>{{ OrderReport::when($order->needed_on->toDateString(), $order->hour()) }}</p>
        <dl class="mt-1 space-y-1 text-sm">
            <div>{{ __('bake_orders.options.given_how.'.$order->given_how) }}@if ($order->place): <span class="font-medium">{{ $order->place }}</span>@endif</div>
            @foreach (['cake_words', 'packing'] as $k)@if ($order->{$k})<div><dt class="inline text-gray-600">{{ __('bake_orders.fields.'.$k) }}:</dt> <dd class="inline font-medium">{{ $order->{$k} }}</dd></div>@endif @endforeach
            @if ($q->notes)<div>{{ $q->notes }}</div>@endif
            @if ($order->isCancelled() && $q->status_reason)<div>{{ __('bake_orders.off.why', ['word' => $q->status_reason]) }}</div>@elseif ($order->ended_on)<div>{{ __('bake_orders.off.rest', ['day' => Display::date($order->ended_on), 'word' => $order->ended_word]) }}</div>@endif
        </dl></section>
    <dl class="card mb-4 grid max-w-2xl grid-cols-3 gap-3 text-sm">@foreach (['total', 'paid', $of['over'] > 0 ? 'over' : 'due'] as $k)<div><dt class="text-gray-600">{{ __('bake_orders.sums.'.$k) }}</dt><dd @class(['text-lg font-semibold', 'text-red-700' => $k === 'over'])>{{ Money::show($of[$k]) }}</dd></div>@endforeach</dl>
    <div class="mb-4 flex flex-wrap gap-2 print:hidden">
        @if ($going && $mayHand)<a href="{{ route('panel.bake_orders.hand_form', $order->id) }}" class="btn-primary !py-3">{{ __('bake_orders.hand.title') }}</a>@endif
        <a href="{{ route('panel.bake_orders.slip', $order->id) }}" class="btn-secondary !py-3" target="_blank" rel="noopener">{{ __('bake_orders.print.slip') }}</a>
        <a href="{{ route('panel.bake_orders.kitchen', $order->id) }}" class="btn-secondary !py-3" target="_blank" rel="noopener">{{ __('bake_orders.print.kitchen') }}</a>
    </div>
    <section class="card mb-4 max-w-2xl"><h2 class="font-semibold">{{ __('bake_orders.parts.goods') }}</h2>
        <ul class="divide-y divide-gray-100 text-sm">@foreach ($lines as $l)<li class="flex justify-between gap-3 py-2.5"><span class="min-w-0"><span class="font-medium">{{ $l['name'] }}</span>@unless ($l['service'])<span class="block text-xs text-gray-600">{{ __('bake_orders.line', ['n' => Fmt::qty($l['ordered'], $l['unit']), 'given' => Fmt::qty($l['given'])]) }}</span>@if ($going && $l['left'] > 0)<span @class(['block text-xs', 'text-amber-800' => ($have[$l['item_id']] ?? 0) < $l['left'], 'text-gray-600' => ($have[$l['item_id']] ?? 0) >= $l['left']])>{{ __('bake_orders.have', ['n' => Fmt::qty($have[$l['item_id']] ?? 0, $l['unit'])]) }}</span>@endif @endunless</span><span class="shrink-0 text-right">{{ Money::show($l['sum']) }}@unless ($l['service'])<span class="block text-xs text-gray-600">{{ Money::show((int) $l['line']->rate_paisa) }}</span>@endunless</span></li>@endforeach</ul>
        @if ((int) $q->discount_paisa > 0)<p class="border-t border-gray-100 pt-2 text-xs text-gray-600">{{ __('bake_orders.discount_in', ['sum' => Money::show((int) $q->discount_paisa)]) }}</p>@endif</section>
    @if ($of['bills'] !== [] || $of['money'] !== [])
        <section class="card mb-4 max-w-2xl"><h2 class="font-semibold">{{ __('bake_orders.parts.papers') }}</h2><ul class="divide-y divide-gray-100 text-sm">
            @foreach ($of['money'] as $r)<li class="flex justify-between gap-2 py-2"><span>{{ __('bake_orders.rows.'.$r['type']) }}<span class="block text-xs text-gray-600">@allowed('core.sales.collection.view')<a href="{{ route('panel.vouchers.show', $r['id']) }}" class="underline decoration-gray-300">{{ $r['number'] }}</a>@else{{ $r['number'] }}@endallowed · {{ $day($r['day']) }}</span></span><span>{{ $r['type'] === 'taken' ? '' : '− ' }}{{ Money::show($r['total']) }}</span></li>@endforeach
            @foreach ($of['bills'] as $r)<li class="flex justify-between gap-2 py-2"><span>{{ __('bake_orders.papers.bill') }}<span class="block text-xs text-gray-600">@allowed('core.sales.sale.view')<a href="{{ route('panel.sales.show', $r['id']) }}" class="underline decoration-gray-300">{{ $r['number'] }}</a>@else{{ $r['number'] }}@endallowed · {{ $day($r['day']) }}</span></span><span class="text-right">{{ Money::show($r['total']) }}@if ($r['back'] > 0)<span class="block text-xs text-gray-600">{{ __('bake_orders.papers.came_back', ['sum' => Money::show($r['back'])]) }}</span>@endif @if ($r['open'] > 0)<span class="block text-xs text-amber-700">{{ __('bake_orders.sums.due') }} {{ Money::show($r['open']) }}</span>@endif</span></li>@endforeach
        </ul></section>
    @endif
    @if ($mayTake && $of['due'] > 0)<details class="card mb-3 max-w-2xl print:hidden" @if ($errors->hasAny(['paid', 'day'])) open @endif><summary class="cursor-pointer font-medium">{{ __('bake_orders.money.take') }}</summary><form method="POST" action="{{ route('panel.bake_orders.money', $order->id) }}" class="mt-3 space-y-3" novalidate>@csrf<input type="hidden" name="form_key" value="{{ $key }}"><input type="hidden" name="day" value="{{ $today }}">@include('bake_orders::partials.money', ['label' => __('bake_orders.fields.paid')])<button type="submit" class="btn-primary !py-3">{{ __('bake_orders.money.take') }}</button></form></details>@endif
    @if ($mayManage && $going)
        <details class="card mb-3 max-w-2xl print:hidden" @if ($errors->hasAny(['occasion', 'needed_on', 'needed_at', 'given_how', 'place', 'cake_words', 'packing'])) open @endif><summary class="cursor-pointer font-medium">{{ __('bake_orders.change') }}</summary><form method="POST" action="{{ route('panel.bake_orders.update', $order->id) }}" class="mt-3 space-y-3" novalidate>@csrf @method('PUT') @include('bake_orders::partials.event')<p class="help">{{ __('bake_orders.help.change') }}</p><button type="submit" class="btn-primary">{{ __('ui.save') }}</button></form></details>
    @endif
    @if ($mayManage && $of['state'] === 'ended')<form method="POST" action="{{ route('panel.bake_orders.resume', $order->id) }}" class="mb-3 print:hidden">@csrf<button type="submit" class="btn-secondary">{{ __('bake_orders.off.resume') }}</button></form>@endif
    @if ($mayOff && $going)
        <details class="card max-w-2xl print:hidden" @if ($errors->hasAny(['word', 'back', 'keep'])) open @endif><summary class="cursor-pointer font-medium text-red-700">{{ __('bake_orders.off.'.($of['state'] === 'new' ? 'title' : 'title_rest')) }}</summary><form method="POST" action="{{ route('panel.bake_orders.off', $order->id) }}" class="mt-3 space-y-3" novalidate>@csrf<input type="hidden" name="form_key" value="{{ $key }}"><x-form.text name="word" :label="__('bake_orders.fields.word')" maxlength="200" required />
            @if ($of['free'] > 0)@include('bake_orders::partials.settle')@endif<button type="submit" class="btn-secondary">{{ __('bake_orders.off.save') }}</button></form></details>
    @elseif ($mayOff && $of['over'] > 0)
        <section class="card max-w-2xl print:hidden"><h2 class="font-semibold">{{ __('bake_orders.off.money') }}</h2><form method="POST" action="{{ route('panel.bake_orders.settle', $order->id) }}" class="mt-2 space-y-3" novalidate>@csrf<input type="hidden" name="form_key" value="{{ $key }}">@include('bake_orders::partials.settle')<button type="submit" class="btn-primary">{{ __('ui.save') }}</button></form></section>
    @endif
</x-layouts.panel>
