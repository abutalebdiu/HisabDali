{{-- M83.01 Brands of one generic by strength and form. Needs $group (BrandSearch), $skip (item id not to show, or null). Added by hand (batch 46). --}}
@php use App\Modules\MedGoods\Support\Medicines; use App\Support\Display; $skip ??= null; @endphp
@foreach ($group['blocks'] as $block)
    @php $rows = array_filter($block['rows'], fn ($r) => (string) $r['med']->item_id !== $skip); @endphp
    @continue($rows === [])
    <div @class(['mt-3', 'rounded-lg border border-amber-300 bg-amber-50 px-3 pt-2' => ! $block['found']])>
        <h3 class="flex flex-wrap items-center gap-2 text-sm font-medium">{{ implode(' · ', array_filter([$block['strength'] !== '' ? $block['strength'] : __('med_goods.search.no_strength'), $block['form']])) }}@if (! $block['found'])<span class="rounded bg-amber-200 px-2 py-0.5 text-xs text-amber-950">{{ __('med_goods.search.different') }}</span>@endif</h3>
        <ul class="divide-y divide-gray-100 text-sm">
            @foreach ($rows as $r)
                <li><a href="{{ route('panel.med_goods.show', $r['med']->item_id) }}" class="flex items-start justify-between gap-3 py-2.5">
                    <span class="min-w-0"><span class="block font-medium underline decoration-gray-300">{{ $r['med']->item->name }}</span>
                        <span class="block text-xs text-gray-600">{{ implode(' · ', array_filter([$r['med']->companyLabel(), $r['med']->shelf ? __('med_goods.shelf_is', ['shelf' => $r['med']->shelf]) : null])) }}</span>
                        <span class="block text-gray-700">@include('med_goods::partials.prices', ['med' => $r['med']])</span></span>
                    <span class="shrink-0 text-right"><span @class(['block font-medium', 'text-emerald-800' => $r['left'] > 0, 'text-gray-500' => $r['left'] <= 0])>{{ $r['left'] > 0 ? Medicines::say($r['med'], $r['left']) : __('med_goods.out') }}</span>
                        @if ($r['next'] && $r['left'] > 0)<span class="block text-xs text-gray-600">{{ __('med_goods.pos.expiry', ['date' => Display::date(\Carbon\CarbonImmutable::parse($r['next']))]) }}</span>@endif
                        @if ($r['over'] > 0)<span class="block text-xs text-rose-700">{{ __('med_goods.over_left', ['qty' => Medicines::say($r['med'], $r['over'])]) }}</span>@endif</span>
                </a></li>
            @endforeach
        </ul>
        @if ($block['more'] > 0)<p class="pb-2 text-sm"><a href="{{ route('panel.med_goods.index', array_filter(['q' => $group['generic']])) }}" class="btn-link !px-0">{{ __('med_goods.search.more', ['n' => Display::number($block['more'])]) }}</a></p>@endif
    </div>
@endforeach
