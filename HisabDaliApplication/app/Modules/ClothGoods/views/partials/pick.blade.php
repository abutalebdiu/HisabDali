{{--
    M62.01 At the counter and on the sale form: the clothes of the shop by good, so that size and colour are two taps away. $to: pos (the
    screen listens to the event cloth:pick) or sale (the first empty line of the form is filled). A help on top of the search, so it shows only
    with javascript. Empty for every other business. Added by hand (batch 37).
--}}
@if (\App\Modules\Reports\Support\ModuleSwitch::on(\App\Support\Access\CurrentBusiness::get(), 'M62') && ($clothes = \App\Modules\ClothGoods\Support\ClothList::forSale(\App\Support\Access\CurrentBusiness::get())) !== [])
    <section class="card mb-3 !py-2 text-sm print:hidden" data-cloth-pick="{{ $to }}" hidden aria-label="{{ __('cloth_goods.pick.title') }}">
        <p class="mb-2 font-medium">{{ __('cloth_goods.pick.title') }}</p>
        <div class="flex flex-wrap gap-2">
            @foreach ($clothes as $cloth)
                <details class="rounded-lg border border-gray-200 px-3 py-2 open:w-full" name="cloth-pick"><summary class="min-h-6 cursor-pointer font-medium">{{ $cloth['name'] }}</summary>
                    <div class="mt-2 flex flex-wrap gap-2">@foreach ($cloth['items'] as $one)<button type="button" data-cloth-item="{{ $one['id'] }}" @class(['min-h-11 rounded-lg border px-3 py-1.5 text-left', 'border-gray-300 bg-white' => ! $one['out'], 'border-dashed border-gray-300 text-gray-600' => $one['out']])><span class="block font-medium">{{ $one['words'] }}</span><span class="block text-xs">{{ $one['out'] ? __('cloth_goods.pick.out') : $one['left'] }}</span></button>@endforeach</div>
                </details>
            @endforeach
        </div>
    </section>
    <script>
        document.addEventListener('DOMContentLoaded', () => {
            const box = document.querySelector('[data-cloth-pick]');
            if (!box) return;
            box.hidden = false;
            box.addEventListener('click', (e) => {
                const button = e.target.closest('[data-cloth-item]');
                if (!button) return;
                const id = button.dataset.clothItem;
                if (box.dataset.clothPick === 'pos') { document.dispatchEvent(new CustomEvent('cloth:pick', { detail: id })); return; }
                const empty = () => [...document.querySelectorAll('[data-sale-form] select[data-item]')].find((s) => s.value === '');
                if (!empty()) document.querySelector('[data-sale-form] [data-add-line]')?.click();
                const select = empty();
                if (!select) return;
                select.value = id;
                select.dispatchEvent(new Event('change', { bubbles: true }));
                select.closest('[data-line]')?.scrollIntoView({ block: 'center' });
                select.closest('[data-line]')?.querySelector('[data-qty]')?.focus();
            });
        });
    </script>
@endif
