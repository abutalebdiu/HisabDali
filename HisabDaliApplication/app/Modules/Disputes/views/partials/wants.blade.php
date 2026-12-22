{{-- M20.02 What is wanted: goods back, a part of the price, or all of it. Needs $choices, $most (paisa) and $left (order line id => thousandths) with $lines when the goods must be named. Added by hand (batch 16). --}}
@php use App\Modules\Ledger\Support\Money; use App\Modules\Stock\Support\Num; use App\Support\Display; @endphp
<x-form.select name="wants" :label="__('dispute.fields.wants')" :options="array_intersect_key(__('dispute.what'), array_flip($choices))" required />
@if (in_array('part', $choices, true))
    <x-form.number name="wants_amount" :label="__('dispute.fields.wants_amount')" :help="__('dispute.most_help', ['most' => Money::show($most)])" :decimals="2" />
@endif
@if ($left !== [] && in_array('return', $choices, true))
    <fieldset class="space-y-3">
        <legend class="label">{{ __('dispute.which_goods') }}</legend>
        <p class="help">{{ __('dispute.which_goods_help') }}</p>
        @foreach ($lines as $line)
            @if (isset($left[(string) $line->id]))
                <x-form.number :name="'lines['.$line->id.']'" :label="__('order_return.buyer.qty', ['item' => $line->title(), 'qty' => Display::quantity(Num::format($left[(string) $line->id], 3)).' '.$line->unit_label])" :decimals="3" />
            @endif
        @endforeach
    </fieldset>
@endif
