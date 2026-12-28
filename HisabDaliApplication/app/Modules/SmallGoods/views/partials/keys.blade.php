{{--
    M66.02 At the counter: the quick keys of the shop, by what they are. One press puts one on the bill, another press one more (the screen
    listens to the event small:pick); "no name" opens a line whose sum is typed. The page is kept by the service worker, so they are there
    without internet too. Shows only with javascript, as the counter itself. Empty for every other business. Needs $outlet. Added by hand
    (batch 39).
--}}
@if (\App\Modules\Reports\Support\ModuleSwitch::on(\App\Support\Access\CurrentBusiness::get(), 'M66') && ($smallKeys = \App\Modules\SmallGoods\Support\SmallKeys::forCounter(\App\Support\Access\CurrentBusiness::get(), $outlet)) !== [])
    <section class="card mb-3 !py-2 text-sm print:hidden" data-small-keys hidden aria-label="{{ __('small_keys.title') }}">
        @foreach (collect($smallKeys)->groupBy('group') as $group => $of)
            <div class="mb-2 last:mb-0"><p class="mb-1 text-xs text-gray-600">{{ __('small_keys.groups.'.$group) }}</p>
                <div class="flex flex-wrap gap-2">@foreach ($of as $one)<button type="button" class="min-h-11 rounded-lg focus-visible:ring-2 active:scale-95" data-small-key="{{ $one['item_id'] }}" data-unit-id="{{ $one['unit_id'] }}" @if ($one['loose']) data-loose @endif>@include('small_goods::partials.key', ['colour' => $one['colour'], 'words' => $one['label'], 'unit' => $one['unit']])</button>@endforeach</div></div>
        @endforeach
    </section>
    <script>
        document.addEventListener('DOMContentLoaded', () => {
            const box = document.querySelector('[data-small-keys]');
            if (!box) return;
            box.hidden = false;
            box.addEventListener('click', (e) => {
                const key = e.target.closest('[data-small-key]');
                if (key) document.dispatchEvent(new CustomEvent('small:pick', { detail: { item_id: key.dataset.smallKey, unit_id: key.dataset.unitId, loose: 'loose' in key.dataset } }));
            });
        });
    </script>
@endif
