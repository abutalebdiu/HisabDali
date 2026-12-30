{{-- Front page of the shop: what buyers get. Moved out of the page so that the admin can put it elsewhere or leave it out (M24.06, batch 15). --}}
@php use App\Support\Site\ShopFacts; @endphp
    <section class="mt-6 grid grid-cols-2 gap-3 lg:grid-cols-4">
        @foreach (ShopFacts::lines(__('site.shop.perks')) as $perk)
            <div class="flex items-center gap-3 rounded-2xl border border-gray-200 bg-white p-4 shadow-sm">
                @include('site.partials.icon-tile', ['icon' => $perk['icon'], 'size' => 'h-10 w-10'])
                <div class="min-w-0 flex-1">
                    <p class="text-sm font-semibold text-gray-900">{{ $perk['title'] }}</p>
                    <p class="text-xs text-gray-500">{{ $perk['text'] }}</p>
                </div>
            </div>
        @endforeach
    </section>
