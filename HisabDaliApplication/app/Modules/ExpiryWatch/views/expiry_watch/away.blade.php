{{-- M60.04 "ফেলে দিলাম": one small form for one lot. Needs $lot, $stores, $today, $formKey. Written by hand (batch 37). --}}
@php use App\Modules\Stock\Support\Num; use App\Modules\Stock\Support\StockQty; use App\Support\Display; $first = array_key_first($stores); @endphp
<x-layouts.panel :title="__('expiry_watch.away.title')">
    <a href="{{ route('panel.expiry_watch.index') }}" class="btn-link !px-0">← {{ __('expiry_watch.title') }}</a>
    <h1 class="mt-1 text-xl font-semibold sm:text-2xl">{{ __('expiry_watch.away.title') }}: {{ $lot->item->name }}</h1>
    <p class="mb-4 text-sm text-gray-600">{{ \App\Modules\FeedGoods\Support\ShopWords::say('feed_goods.lots.lot', ['no' => $lot->lot_no]) }} · {{ Display::date($lot->expires_on) }} · {{ __('feed_goods.lots.left', ['qty' => StockQty::text($lot->item, $lot->qty_balance)]) }}</p>
    <form method="POST" action="{{ route('panel.expiry_watch.away.store', $lot) }}" class="card max-w-xl space-y-4" novalidate>
        @csrf
        <input type="hidden" name="form_key" value="{{ old('form_key', $formKey) }}">
        @if (count($stores) === 1)<input type="hidden" name="store_id" value="{{ $first }}">
        @else<x-form.select name="store_id" :label="__('expiry_watch.fields.store_id')" :options="array_map(fn ($s) => $s['name'].' ('.StockQty::text($lot->item, Num::format($s['qty'], 3)).')', $stores)" :value="$first" required />@endif
        <x-form.number name="qty" :label="__('expiry_watch.fields.qty').' ('.$lot->item->unitSymbol().')'" :value="rtrim(rtrim(Num::format($stores[$first]['qty'], 3), '0'), '.')" :decimals="3" required />
        <x-form.text name="reason" :label="__('expiry_watch.fields.reason')" :value="$lot->isExpired($today) ? __('expiry_watch.away.why') : ''" maxlength="200" required />
        <x-form.date name="done_on" :label="__('expiry_watch.fields.done_on')" :value="$today" :max="$today" required />
        <p class="text-sm text-gray-600">{{ __('expiry_watch.away.help') }}</p>
        <button type="submit" class="btn-primary w-full justify-center sm:w-auto">{{ __('ui.save') }}</button>
    </form>
</x-layouts.panel>
