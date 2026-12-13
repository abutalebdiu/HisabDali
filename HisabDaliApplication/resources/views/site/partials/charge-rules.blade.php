@php use App\Support\Display; use App\Modules\Settings\ShopRules; $free = ShopRules::freeFrom(); @endphp
{{--
    The admin's extra delivery rules in one or two short lines (M19.09):
    per product line instead of per seller, and free delivery from an amount.
    Prints nothing when both are at their defaults.
--}}
@if (ShopRules::get('basis') === 'item' || $free !== null)
    <ul class="{{ $class ?? 'mt-3 space-y-1 text-sm text-gray-700' }}">
        @if (ShopRules::get('basis') === 'item')
            <li>{{ __('site.shop.rule_per_item') }}</li>
        @endif
        @if ($free !== null)
            <li class="font-medium text-emerald-800">{{ __('site.shop.rule_free', ['amount' => Display::number(number_format($free))]) }}</li>
        @endif
    </ul>
@endif
