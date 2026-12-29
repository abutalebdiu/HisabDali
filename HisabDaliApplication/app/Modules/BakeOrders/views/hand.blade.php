{{-- M67.03 Goods of an order are handed over, all or a part, with the bill. Needs $order, $of, $lines, $have, $today, $formKey, $accounts, $cash, $mayTake. Written by hand (batch 40). --}}
@php use App\Modules\CoreReports\Support\Fmt; use App\Modules\Ledger\Support\Money; use App\Modules\Stock\Support\Num; $goods = array_filter($lines, fn ($l) => ! $l['service']); @endphp
<x-layouts.panel :title="__('bake_orders.hand.title')">
    <a href="{{ route('panel.bake_orders.show', $order->id) }}" class="btn-link !px-0">← {{ $order->number() }}</a>
    <h1 class="mb-1 mt-1 text-xl font-semibold sm:text-2xl">{{ __('bake_orders.hand.title') }}: {{ $order->customer() }}</h1>
    <p class="mb-3 text-sm text-gray-600">{{ __('bake_orders.hand.intro') }}</p>
    <form method="POST" action="{{ route('panel.bake_orders.hand', $order->id) }}" class="max-w-2xl space-y-4" novalidate>@csrf
        <input type="hidden" name="form_key" value="{{ is_string(old('form_key')) ? old('form_key') : $formKey }}">
        @foreach (['form', 'lines', 'items'] as $f)@error($f)<p class="error">{{ $message }}</p>@enderror @endforeach
        <section class="card divide-y divide-gray-100 !py-1">
            @foreach ($goods as $id => $l)<div class="grid grid-cols-3 items-start gap-3 py-3"><label for="lines_{{ $id }}" class="col-span-2"><span class="font-medium">{{ $l['name'] }}</span><span @class(['block text-xs', 'text-amber-800' => ($have[$l['item_id']] ?? 0) < $l['left'], 'text-gray-600' => ($have[$l['item_id']] ?? 0) >= $l['left']])>{{ __('bake_orders.hand.left', ['n' => Fmt::qty($l['left'], $l['unit'])]) }} · {{ __('bake_orders.have', ['n' => Fmt::qty($have[$l['item_id']] ?? 0, $l['unit'])]) }}</span></label><div><x-form.number :name="'lines['.$id.']'" :id="'lines_'.$id" :value="rtrim(rtrim(Num::format($l['left'], 3), '0'), '.')" :decimals="3" class="!py-3 text-lg" />@foreach (['qty', 'stock_location_id'] as $k)@error('lines.'.$id.'.'.$k)<p class="error">{{ $message }}</p>@enderror @endforeach</div></div>@endforeach
            @foreach ($lines as $l)@if ($l['service'])<p class="py-3 text-sm">{{ __('bake_orders.hand.carry', ['name' => $l['name'], 'sum' => Money::show($l['sum'])]) }}</p>@endif @endforeach
        </section>
        <section class="card space-y-3"><p>{{ __('bake_orders.sums.due') }}: <span class="text-lg font-semibold">{{ Money::show($of['due']) }}</span>@if ($of['paid'] > 0) <span class="text-sm text-gray-600">{{ __('bake_orders.hand.paid_before', ['sum' => Money::show($of['paid'])]) }}</span>@endif</p>
            @if ($mayTake && $of['due'] > 0)@include('bake_orders::partials.money', ['label' => __('bake_orders.fields.paid_now'), 'help' => __('bake_orders.help.owed')])@endif
            <x-form.date name="day" :label="__('bake_orders.fields.day')" :value="$today" :max="$today" required />
            @if ($errors->has('override_reason') || old('override_reason'))<x-form.text name="override_reason" :label="__('bake_orders.fields.override_reason')" maxlength="200" />@endif</section>
        <button type="submit" class="btn-primary w-full justify-center !py-3 sm:w-auto">{{ __('bake_orders.hand.save') }}</button>
    </form>
</x-layouts.panel>
