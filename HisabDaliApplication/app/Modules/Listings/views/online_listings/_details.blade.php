{{--
    M15.11 The rows and fields of an online product, for the seller and the
    admin. Needs $listing and $rows (variant, price, and orderable for the
    seller). Added by hand (batch 12).
--}}
@php
    use App\Modules\Ledger\Support\Money;
    use App\Modules\Stock\Support\Num;
    use App\Support\Display;
@endphp
@if ($listing->isBig())
    @include('big_listings::partials.facts', ['big' => $listing->big])
@else
<section class="card mb-4">
    <h2 class="font-semibold mb-2">{{ __('online_listings.sections.sell') }}</h2>
    <ul class="divide-y divide-gray-100 text-sm">
        @foreach ($rows as $row)
            @php $v = $row['variant']; @endphp
            <li class="py-3 flex flex-wrap justify-between gap-x-4 gap-y-1">
                <div class="min-w-0">
                    <p class="font-medium">{{ $v->title() }}</p>
                    @if (filled($v->label))<p class="text-xs text-gray-500">{{ __('online_listings.review.own_item') }}: {{ $v->item?->name }}</p>@endif
                    <p class="text-xs text-gray-500">{{ __('online_listings.rows.order_rule', ['min' => $v->qtyText($v->min_order)]) }}, {{ __('online_listings.rows.step_rule', ['step' => $v->qtyText($v->order_step)]) }}@if ($v->max_order !== null), {{ __('online_listings.rows.max_rule', ['max' => $v->qtyText($v->max_order)]) }}@endif</p>
                    @foreach ($v->tiers as $tier)
                        <p class="text-xs text-emerald-800">{{ __('online_listings.rows.tier_line', ['qty' => $v->qtyText($tier->min_qty), 'price' => Money::show($tier->price_paisa)]) }}</p>
                    @endforeach
                </div>
                <div class="text-right">
                    <p class="font-semibold">{{ $row['price'] === null ? __('online_listings.no_price') : Money::show($row['price']).' / '.$v->unitLabel() }}</p>
                    @isset($row['orderable'])
                        <p class="text-xs text-gray-500">{{ __('online_listings.rows.orderable') }}: {{ $row['orderable'] > 0 ? $v->qtyText(Num::format($row['orderable'], 3)) : __('online_listings.rows.none_left') }}</p>
                    @endisset
                </div>
            </li>
        @endforeach
    </ul>
</section>
@endif
<dl class="card grid gap-x-6 gap-y-2 text-sm sm:grid-cols-[12rem_1fr]">
    <dt class="text-gray-500">{{ __('online_listings.fields.name') }}</dt><dd>{{ $listing->name }}</dd>
    @if ($listing->name_en)<dt class="text-gray-500">{{ __('online_listings.fields.name_en') }}</dt><dd>{{ $listing->name_en }}</dd>@endif
    <dt class="text-gray-500">{{ __('online_listings.fields.category_id') }}</dt><dd>{{ $listing->category?->optionLabel() }}</dd>
    <dt class="text-gray-500">{{ __('online_listings.fields.description') }}</dt><dd class="whitespace-pre-line">{{ $listing->description ?: '—' }}</dd>
    @foreach ($listing->specRows() as $spec)
        <dt class="text-gray-500">{{ $spec['label'] }}</dt><dd>{{ $spec['value'] }}</dd>
    @endforeach
    @if (! $listing->isBig())
    <dt class="text-gray-500">{{ __('online_listings.fields.stock_location_id') }}</dt><dd>{{ $listing->store?->name ?? '—' }}</dd>
    <dt class="text-gray-500">{{ __('online_listings.fields.sale_scope') }}</dt><dd>{{ __('online_listings.options.sale_scope.'.$listing->sale_scope) }}</dd>
    <dt class="text-gray-500">{{ __('online_listings.fields.return_rule') }}</dt><dd>{{ __('online_listings.options.return_rule.'.$listing->return_rule) }}@if ($listing->return_note)<br>{{ $listing->return_note }}@endif</dd>
    @endif
    @if ($listing->weight_kg !== null)<dt class="text-gray-500">{{ __('online_listings.fields.weight_kg') }}</dt><dd>{{ Display::quantity($listing->weight_kg) }}</dd>@endif
    @foreach (['length_cm', 'width_cm', 'height_cm'] as $side)
        @if ($listing->{$side} !== null)<dt class="text-gray-500">{{ __('online_listings.fields.'.$side) }}</dt><dd>{{ Display::number($listing->{$side}) }}</dd>@endif
    @endforeach
</dl>
