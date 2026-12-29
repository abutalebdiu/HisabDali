{{-- M70.05 One order: when and where, each product with where its pieces are, giving it to production, deliveries, money, and what can be done next. Needs $order, $of, $lines, $own, $moves, $given, $today, $readyOn, $formKey, $accounts, $cash, $may*, $seesMakes. Written by hand (batch 42). --}}
@php
    use App\Modules\CoreReports\Support\Fmt; use App\Modules\Ledger\Support\Money; use App\Modules\Stock\Support\Num; use App\Support\Display;
    $going = in_array($of['state'], ['new', 'making', 'part'], true); $q = $order->quotation; $key = is_string(old('form_key')) ? old('form_key') : $formKey;
    $short = array_filter($lines, fn ($l, $id) => $l['still'] > 0 && isset($own[$l['item_id']]), ARRAY_FILTER_USE_BOTH); $makes = array_filter($lines, fn ($l) => $l['makes'] !== []);
@endphp
<x-layouts.panel :title="$order->number()">
    <a href="{{ route('panel.factory_buyers.index') }}" class="btn-link !px-0">← {{ __('factory_buyers.title') }}</a>
    <h1 class="mt-1 text-xl font-semibold sm:text-2xl">{{ $order->buyer() }}</h1>
    <p class="text-sm text-gray-600">{{ implode(' · ', array_filter([$order->number(), $order->buyer_number ? __('factory_buyers.his_number', ['n' => $order->buyer_number]) : null])) }}</p>
    <p class="mb-2 mt-1 space-x-1">@include('factory_buyers::partials.state')</p>
    @error('form')<p class="error mb-3">{{ $message }}</p>@enderror @error('status')<p class="error mb-3">{{ $message }}</p>@enderror
    <section class="card mb-4 max-w-2xl"><p @class(['text-lg font-semibold', 'text-red-700' => $of['late']])>{{ __('factory_buyers.needed', ['day' => Display::date($order->needed_on)]) }}</p>
        <dl class="mt-1 space-y-1 text-sm">
            @foreach (['place', 'packing'] as $k)@if ($order->{$k})<div><dt class="inline text-gray-600">{{ __('factory_buyers.fields.'.$k) }}:</dt> <dd class="inline font-medium">{{ $order->{$k} }}</dd></div>@endif @endforeach
            @if ($q->notes)<div>{{ $q->notes }}</div>@endif
            @if ($order->isCancelled() && $q->status_reason)<div>{{ __('factory_buyers.off.why', ['word' => $q->status_reason]) }}</div>@elseif ($order->ended_on)<div>{{ __('factory_buyers.off.rest', ['day' => Display::date($order->ended_on), 'word' => $order->ended_word]) }}</div>@endif
        </dl></section>
    <dl class="card mb-4 grid max-w-2xl grid-cols-3 gap-3 text-sm">@foreach (['total', 'paid', $of['over'] > 0 ? 'over' : 'due'] as $k)<div><dt class="text-gray-600">{{ __('factory_buyers.sums.'.$k) }}</dt><dd @class(['text-lg font-semibold', 'text-red-700' => $k === 'over'])>{{ Money::show($of[$k]) }}</dd></div>@endforeach</dl>
    @if ($going && $mayHand)<p class="mb-4 print:hidden"><a href="{{ route('panel.factory_buyers.hand_form', $order->id) }}" class="btn-primary !py-3">{{ __('factory_buyers.hand.title') }}</a></p>@endif

    <section class="card mb-4 max-w-2xl"><h2 class="font-semibold">{{ __('factory_buyers.parts.goods') }}</h2>
        <ul class="divide-y divide-gray-100 text-sm">@foreach ($lines as $l)<li class="py-2.5"><div class="flex justify-between gap-3"><span class="min-w-0"><span class="font-medium">{{ $l['name'] }}</span><span class="block text-xs text-gray-600">{{ Money::show((int) $l['line']->rate_paisa) }}</span></span><span class="shrink-0 font-medium">{{ Money::show($l['sum']) }}</span></div>
            <dl class="mt-1 flex flex-wrap gap-x-4 gap-y-1 text-xs">@foreach (['ordered' => $l['ordered'], 'given' => $l['given']] + ($going ? ['store' => $l['store'], 'making' => $l['making'], 'still' => $l['still']] : []) as $k => $v)<div><dt class="inline text-gray-600">{{ __('factory_buyers.line.'.$k) }}</dt> <dd @class(['inline font-semibold', 'text-amber-800' => $k === 'still' && $v > 0])>{{ Fmt::qty($v, $l['unit']) }}</dd></div>@endforeach @if ($l['back'] > 0)<div class="text-amber-800">{{ __('factory_buyers.came_back', ['n' => Fmt::qty($l['back'], $l['unit'])]) }}</div>@endif</dl></li>@endforeach</ul>
        @if ((int) $q->discount_paisa > 0)<p class="border-t border-gray-100 pt-2 text-xs text-gray-600">{{ __('factory_buyers.discount_in', ['sum' => Money::show((int) $q->discount_paisa)]) }}</p>@endif
        @if ($going)<p class="help">{{ __('factory_buyers.line_help') }}</p>@endif</section>

    @if ($seesMakes && $makes !== [])
        <section class="card mb-4 max-w-2xl text-sm"><h2 class="font-semibold">{{ __('factory_buyers.make.orders') }}</h2><ul class="divide-y divide-gray-100">@foreach ($makes as $l)@foreach ($l['makes'] as $m)<li class="flex justify-between gap-3 py-2"><span><a class="underline" href="{{ route('panel.factory_orders.show', $m['id']) }}">{{ Display::digits($m['code']) }}</a> · {{ $l['name'] }}</span><span class="text-right">{{ __('factory_buyers.make.so_far', ['qty' => Fmt::qty($m['qty'], $l['unit']), 'good' => Fmt::qty($m['good'])]) }}<span class="block text-xs text-gray-600">{{ __('factory_orders.states.'.$m['state']) }}</span></span></li>@endforeach @endforeach</ul></section>
    @endif
    @if ($going && $mayMake && ($short !== [] || $errors->has('make') || $errors->has('ready_on')))
        <section class="card mb-4 max-w-2xl border-amber-300 print:hidden"><h2 class="font-semibold">{{ __('factory_buyers.make.title') }}</h2><p class="text-sm text-gray-600">{{ __('factory_buyers.make.intro') }}</p>
            <form method="POST" action="{{ route('panel.factory_buyers.produce', $order->id) }}" class="mt-3 space-y-3" novalidate>@csrf<input type="hidden" name="form_key" value="{{ $key }}">@error('make')<p class="error">{{ $message }}</p>@enderror
                @foreach ($short as $id => $l)<div class="grid grid-cols-3 items-center gap-3"><label for="make_{{ $id }}" class="col-span-2 text-sm font-medium">{{ $l['name'] }} ({{ $l['unit'] }})</label><x-form.number :name="'lines['.$id.']'" :id="'make_'.$id" :value="rtrim(rtrim(Num::format($l['still'], 3), '0'), '.')" :decimals="3" /></div>@endforeach
                <div class="max-w-xs"><x-form.date name="ready_on" :label="__('factory_buyers.fields.ready_on')" :value="$readyOn" :min="$today" /></div><button type="submit" class="btn-primary">{{ __('factory_buyers.make.button') }}</button></form></section>
    @endif

    @if ($moves->isNotEmpty())
        <section class="card mb-4 max-w-2xl text-sm"><h2 class="font-semibold">{{ __('factory_buyers.parts.given') }}</h2><ul class="divide-y divide-gray-100">@foreach ($moves as $m) @php $stands = (bool) $m->voucher?->isPosted(); @endphp
            <li @class(['py-2.5', 'text-gray-500' => ! $stands])><div class="flex justify-between gap-3"><span class="min-w-0"><span class="font-medium">{{ $m->voucher ? Display::date($m->voucher->voucher_date) : '' }}</span> @foreach ($given[$m->id] as $id => $n)<span class="block">{{ $lines[$id]['name'] ?? '' }}: {{ Fmt::qty($n, $lines[$id]['unit'] ?? '') }}</span>@endforeach
                @if ($m->took_by || $m->vehicle)<span class="block text-gray-600">{{ implode(' · ', array_filter([$m->took_by, $m->vehicle])) }}</span>@endif @if ($m->more_word)<span class="block text-gray-600">{{ __('factory_buyers.given.more', ['word' => $m->more_word]) }}</span>@endif @unless ($stands)<span class="block">{{ __('factory_buyers.given.gone') }}</span>@endunless</span>
                @if ($stands)<a href="{{ route('panel.factory_buyers.paper', [$order->id, $m->id]) }}" class="btn-secondary shrink-0 self-start !px-3 !py-1.5" target="_blank" rel="noopener">{{ __('factory_buyers.given.paper') }}</a>@endif</div></li>@endforeach</ul><p class="help">{{ __('factory_buyers.help.back_goods') }}</p></section>
    @endif
    @if ($of['bills'] !== [] || $of['money'] !== [])
        <section class="card mb-4 max-w-2xl"><h2 class="font-semibold">{{ __('factory_buyers.parts.papers') }}</h2><ul class="divide-y divide-gray-100 text-sm">
            @foreach ($of['money'] as $r)<li class="flex justify-between gap-2 py-2"><span>{{ __('factory_buyers.rows.'.$r['type']) }}<span class="block text-xs text-gray-600">@allowed('core.sales.collection.view')<a href="{{ route('panel.vouchers.show', $r['id']) }}" class="underline decoration-gray-300">{{ $r['number'] }}</a>@else{{ $r['number'] }}@endallowed · {{ Fmt::date($r['day']) }}</span></span><span>{{ $r['type'] === 'taken' ? '' : '− ' }}{{ Money::show($r['total']) }}</span></li>@endforeach
            @foreach ($of['bills'] as $r)<li class="flex justify-between gap-2 py-2"><span>{{ __('factory_buyers.papers.bill') }}<span class="block text-xs text-gray-600">@allowed('core.sales.sale.view')<a href="{{ route('panel.sales.show', $r['id']) }}" class="underline decoration-gray-300">{{ $r['number'] }}</a>@else{{ $r['number'] }}@endallowed · {{ Fmt::date($r['day']) }}</span></span><span class="text-right">{{ Money::show($r['total']) }}@if ($r['back'] > 0)<span class="block text-xs text-gray-600">{{ __('factory_buyers.papers.came_back', ['sum' => Money::show($r['back'])]) }}</span>@endif @if ($r['open'] > 0)<span class="block text-xs text-amber-700">{{ __('factory_buyers.sums.due') }} {{ Money::show($r['open']) }}</span>@endif</span></li>@endforeach
        </ul></section>
    @endif
    @if ($mayTake && $of['due'] > 0)<details class="card mb-3 max-w-2xl print:hidden" @if ($errors->hasAny(['paid', 'day'])) open @endif><summary class="cursor-pointer font-medium">{{ __('factory_buyers.money.take') }}</summary><form method="POST" action="{{ route('panel.factory_buyers.money', $order->id) }}" class="mt-3 space-y-3" novalidate>@csrf<input type="hidden" name="form_key" value="{{ $key }}"><input type="hidden" name="day" value="{{ $today }}">@include('factory_buyers::partials.money', ['label' => __('factory_buyers.fields.paid')])<button type="submit" class="btn-primary !py-3">{{ __('factory_buyers.money.take') }}</button></form></details>@endif
    @if ($mayOff && ! $going && $of['over'] > 0 || $mayOff && $of['state'] === 'part' && $of['over'] > 0)
        <section class="card mb-3 max-w-2xl print:hidden"><h2 class="font-semibold">{{ __('factory_buyers.off.money') }}</h2><form method="POST" action="{{ route('panel.factory_buyers.settle', $order->id) }}" class="mt-2 space-y-3" novalidate>@csrf<input type="hidden" name="form_key" value="{{ $key }}">@include('factory_buyers::partials.settle', ['sum' => $of['over']])<button type="submit" class="btn-primary">{{ __('ui.save') }}</button></form></section>
    @endif
    @if ($mayManage && $going)
        <details class="card mb-3 max-w-2xl print:hidden" @if ($errors->hasAny(['needed_on', 'buyer_number', 'place', 'packing'])) open @endif><summary class="cursor-pointer font-medium">{{ __('factory_buyers.change') }}</summary><form method="POST" action="{{ route('panel.factory_buyers.update', $order->id) }}" class="mt-3 space-y-3" novalidate>@csrf @method('PUT') @include('factory_buyers::partials.order_fields')<p class="help">{{ __('factory_buyers.help.change') }}</p><button type="submit" class="btn-primary">{{ __('ui.save') }}</button></form></details>
    @endif
    @if ($mayManage && $of['state'] === 'ended')<form method="POST" action="{{ route('panel.factory_buyers.resume', $order->id) }}" class="mb-3 print:hidden">@csrf<button type="submit" class="btn-secondary">{{ __('factory_buyers.off.resume') }}</button></form>@endif
    @if ($mayHand && $of['state'] === 'done')<p class="mb-3 print:hidden"><a href="{{ route('panel.factory_buyers.hand_form', $order->id) }}" class="btn-link !px-0">{{ __('factory_buyers.hand.more') }}</a></p>@endif
    @if ($mayOff && $going)
        <details class="card max-w-2xl print:hidden" @if ($errors->hasAny(['word', 'back', 'keep'])) open @endif><summary class="cursor-pointer font-medium text-red-700">{{ __('factory_buyers.off.'.($of['state'] === 'part' ? 'title_rest' : 'title')) }}</summary><form method="POST" action="{{ route('panel.factory_buyers.off', $order->id) }}" class="mt-3 space-y-3" novalidate>@csrf<input type="hidden" name="form_key" value="{{ $key }}"><x-form.text name="word" :label="__('factory_buyers.fields.word')" maxlength="200" required />
            @if ($makes !== [])<p class="text-sm text-gray-600">{{ __('factory_buyers.off.making') }}</p>@endif @if ($of['free'] > 0)@include('factory_buyers::partials.settle', ['sum' => $of['free']])@endif<button type="submit" class="btn-secondary">{{ __('factory_buyers.off.save') }}</button></form></details>
    @endif
</x-layouts.panel>
