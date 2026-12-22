{{-- M17.08 The seller writes the real weight or a lower price before the goods leave. Needs $order. Added by hand (batch 14). --}}
@php use App\Modules\Ledger\Support\Money; use App\Modules\Settings\ShopRules; use App\Support\Display; @endphp
<details class="card" @if ($errors->has('change') || $errors->has('qty.*') || $errors->has('change_reason')) open @endif>
    <summary class="btn-link !px-0 cursor-pointer text-sm">{{ __('order_change.title') }}</summary>
    <form method="POST" action="{{ route('panel.seller_orders.change', $order) }}" class="mt-2 max-w-xl space-y-3" novalidate>
        @csrf
        <p class="text-sm text-gray-600">{{ __('order_change.help', ['percent' => Display::number(ShopRules::get('weight_less'))]) }}</p>
        @foreach ($order->takenLines() as $line)
            <fieldset class="grid gap-3 sm:grid-cols-2">
                <legend class="text-sm font-medium">{{ $line->title() }}: {{ $line->qtyText() }} × {{ Money::show($line->rate_paisa) }}</legend>
                <x-form.number :name="'qty['.$line->id.']'" :id="'c_qty_'.$line->id" :label="__('order_change.qty').' ('.$line->unit_label.')'" :placeholder="Display::quantity($line->qty)" :decimals="3" />
                <x-form.number :name="'rates['.$line->id.']'" :id="'c_rate_'.$line->id" :label="__('order_change.rate')" :placeholder="Display::digits(Money::toTaka($line->rate_paisa))" :decimals="2" />
            </fieldset>
        @endforeach
        <x-form.select name="change_reason" :label="__('order_change.reason')" :options="__('order_change.reasons')" required />
        <x-form.text name="note" :label="__('order_change.note')" maxlength="300" />
        <button type="submit" class="btn-secondary">{{ __('order_change.save') }}</button>
    </form>
</details>
