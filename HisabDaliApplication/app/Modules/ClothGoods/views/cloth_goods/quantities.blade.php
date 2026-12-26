{{-- M62.01 The grid of a good to type quantities in: goods that came (the purchase form follows) or what is in the shop already. Needs $good, $variants, $opening, $stores. Written by hand (batch 37). --}}
@php
    use App\Modules\ClothGoods\Support\ClothList; use App\Support\Display;
    $at = $opening ? 'opening' : 'arrived'; $today = now('Asia/Dhaka')->toDateString();
@endphp
<x-layouts.panel :title="__('cloth_goods.'.$at.'.title').': '.$good->name">
    <a href="{{ route('panel.cloth_goods.show', $good) }}" class="btn-link !px-0">← {{ $good->name }}</a>
    <h1 class="mb-1 mt-1 text-xl font-semibold sm:text-2xl">{{ __('cloth_goods.'.$at.'.title') }}</h1>
    <p class="mb-4 max-w-2xl text-sm text-gray-600">{{ __('cloth_goods.'.$at.'.help') }}</p>
    @if ($variants->isEmpty())
        <p class="card text-gray-600">{{ __('cloth_goods.'.$at.'.none') }}</p>
    @else
        <form method="POST" action="{{ route('panel.cloth_goods.'.$at.'.store', $good) }}" class="max-w-3xl space-y-4" novalidate>
            @csrf
            @error('qty')<p class="error" role="alert">{{ $message }}</p>@enderror
            @foreach (ClothList::designs($variants) as $design)
                @php $grid = ClothList::grid($variants, $design); @endphp
                <section class="card">
                    @if ($design !== '')<h2 class="mb-2 font-semibold">{{ $design }}</h2>@endif
                    <div class="overflow-x-auto"><table class="text-sm">
                        <thead><tr><th class="px-2 py-1 text-left font-medium">{{ __('cloth_goods.columns.size') }}</th>@foreach ($grid['colours'] as $colour)<th class="px-2 py-1 text-left font-medium">{{ $colour === '' ? __('cloth_goods.fields.qty') : $colour }}</th>@endforeach</tr></thead>
                        <tbody>@foreach ($grid['sizes'] as $size)<tr class="border-t border-gray-100"><th class="px-2 py-2 text-left align-top font-medium">{{ $size === '' ? __('cloth_goods.no_size') : Display::digits($size) }}</th>
                            @foreach ($grid['colours'] as $colour)<td class="min-w-24 px-2 py-2 align-top">@if ($v = $grid['cells']['s'.$size]['c'.$colour] ?? null)<x-form.number name="qty[{{ $v->id }}]" :decimals="$good->unit?->key === 'piece' ? 0 : 3" :aria-label="$v->item->name" />@unless ($opening)<span class="text-xs text-gray-600">{{ __('cloth_goods.arrived.here', ['qty' => Display::quantity($v->item->stockQty())]) }}</span>@endunless @endif</td>@endforeach</tr>@endforeach</tbody></table></div>
                </section>
            @endforeach
            <section class="card grid gap-4 sm:grid-cols-2">
                <x-form.number name="rate" :label="__('cloth_goods.fields.rate')" :value="$good->buy_price" :decimals="2" :help="$opening ? null : __('cloth_goods.arrived.rate_help')" />
                @if ($opening)<x-form.date name="day" :label="__('cloth_goods.fields.day')" :value="$today" :max="$today" required />@if (count($stores) > 1)<x-form.select name="store_id" :label="__('cloth_goods.fields.store_id')" :options="$stores" :value="array_key_first($stores)" />@endif @endif
            </section>
            <button type="submit" class="btn-primary">{{ __('cloth_goods.'.$at.'.button') }}</button>
        </form>
    @endif
</x-layouts.panel>
