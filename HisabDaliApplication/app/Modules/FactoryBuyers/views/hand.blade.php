{{-- M70.05 Goods of an order go out, all or a part, with the bill of that part. Needs $order, $of, $lines (BuyerBook::lines), $today, $formKey, $accounts, $cash, $mayTake. Written by hand (batch 42). --}}
@php use App\Modules\CoreReports\Support\Fmt; use App\Modules\Ledger\Support\Money; use App\Modules\Stock\Support\Num; $done = $of['state'] === 'done'; @endphp
<x-layouts.panel :title="__('factory_buyers.hand.title')">
    <a href="{{ route('panel.factory_buyers.show', $order->id) }}" class="btn-link !px-0">← {{ $order->number() }}</a>
    <h1 class="mb-1 mt-1 text-xl font-semibold sm:text-2xl">{{ __('factory_buyers.hand.title') }}: {{ $order->buyer() }}</h1>
    <p class="mb-3 max-w-2xl text-sm text-gray-600">{{ __($done ? 'factory_buyers.hand.more_help' : 'factory_buyers.hand.intro') }}</p>
    <form method="POST" action="{{ route('panel.factory_buyers.hand', $order->id) }}" class="max-w-2xl space-y-4" novalidate>@csrf
        <input type="hidden" name="form_key" value="{{ is_string(old('form_key')) ? old('form_key') : $formKey }}">
        @foreach (['form', 'lines', 'items'] as $f)@error($f)<p class="error">{{ $message }}</p>@enderror @endforeach
        <section class="card divide-y divide-gray-100 !py-1">
            @foreach ($lines as $id => $l)<div class="grid grid-cols-3 items-start gap-3 py-3"><label for="lines_{{ $id }}" class="col-span-2"><span class="font-medium">{{ $l['name'] }}</span><span @class(['block text-xs', 'text-amber-800' => $l['held'] < $l['left'], 'text-gray-600' => $l['held'] >= $l['left']])>{{ __('factory_buyers.hand.left', ['n' => Fmt::qty($l['left'], $l['unit'])]) }} · {{ __('factory_buyers.have', ['n' => Fmt::qty($l['held'], $l['unit'])]) }}</span></label>
                <div><x-form.number :name="'lines['.$id.']'" :id="'lines_'.$id" :value="min($l['left'], $l['held']) > 0 ? rtrim(rtrim(Num::format(min($l['left'], $l['held']), 3), '0'), '.') : null" :decimals="3" class="!py-3 text-lg" />@foreach (['qty', 'stock_location_id'] as $k)@error('lines.'.$id.'.'.$k)<p class="error">{{ $message }}</p>@enderror @endforeach</div></div>@endforeach
            @if ($done || $errors->has('more_word') || old('more_word'))<div class="py-3"><x-form.text name="more_word" :label="__('factory_buyers.fields.more_word')" maxlength="200" /></div>@endif
        </section>
        <section class="card grid gap-3 sm:grid-cols-3"><x-form.date name="day" :label="__('factory_buyers.fields.day')" :value="$today" :max="$today" required /><x-form.text name="took_by" :label="__('factory_buyers.fields.took_by')" maxlength="80" autocomplete="off" /><x-form.text name="vehicle" :label="__('factory_buyers.fields.vehicle')" maxlength="80" autocomplete="off" :help="__('factory_buyers.help.vehicle')" /></section>
        <section class="card space-y-3"><p>{{ __('factory_buyers.sums.due') }}: <span class="text-lg font-semibold">{{ Money::show($of['due']) }}</span>@if ($of['paid'] > 0) <span class="text-sm text-gray-600">{{ __('factory_buyers.hand.paid_before', ['sum' => Money::show($of['paid'])]) }}</span>@endif</p>
            @if ($mayTake && $of['due'] > 0)@include('factory_buyers::partials.money', ['label' => __('factory_buyers.fields.paid_now'), 'help' => __('factory_buyers.help.owed')])@endif
            @if ($errors->has('override_reason') || old('override_reason'))<x-form.text name="override_reason" :label="__('factory_buyers.fields.override_reason')" maxlength="200" />@endif</section>
        <button type="submit" class="btn-primary w-full justify-center !py-3 sm:w-auto">{{ __('factory_buyers.hand.save') }}</button>
    </form>
</x-layouts.panel>
