{{--
    M17.08 What the buyer really took, inside the form that finishes an
    order. Empty = as it says above. Needs $order and $spoiled (ask for the
    spoiled part of what comes back). Added by hand (batch 14).
--}}
@php use App\Modules\Ledger\Support\Money; use App\Support\Display; @endphp
<details class="sm:col-span-2" @if ($errors->has('took.*') || $errors->has('rates.*') || $errors->has('spoiled.*') || array_filter((array) old('took'), filled(...)) || array_filter((array) old('rates'), filled(...))) open @endif>
    <summary class="btn-link !px-0 cursor-pointer text-sm">{{ __('seller_order.real.title') }}</summary>
    <p class="mt-1 text-sm text-gray-600">{{ __('seller_order.real.help') }}</p>
    @foreach ($order->takenLines() as $line)
        <fieldset class="mt-3 grid gap-3 sm:grid-cols-3">
            <legend class="text-sm font-medium">{{ $line->title() }}: {{ $line->qtyText() }} × {{ Money::show($line->rate_paisa) }}</legend>
            <x-form.number :name="'took['.$line->id.']'" :id="'took_'.$line->id" :label="__('seller_order.real.took').' ('.$line->unit_label.')'" :placeholder="Display::quantity($line->qty)" :decimals="3" />
            <x-form.number :name="'rates['.$line->id.']'" :id="'rate_'.$line->id" :label="__('seller_order.real.rate')" :placeholder="Display::digits(Money::toTaka($line->rate_paisa))" :decimals="2" />
            @if ($spoiled)<x-form.number :name="'spoiled['.$line->id.']'" :id="'bad_'.$line->id" :label="__('seller_order.real.spoiled').' ('.$line->unit_label.')'" :decimals="3" />@endif
        </fieldset>
    @endforeach
</details>
