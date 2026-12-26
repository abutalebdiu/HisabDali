{{-- M64.01 The usual goods of the shop with one press: tick sizes of rod, cement, bricks, sand, stone. Written by hand (batch 38). --}}
@php use App\Modules\BuildGoods\Requests\UsualGoodsRequest; use App\Modules\BuildGoods\Support\BuildSettings; $sizes = collect(BuildSettings::rodSizes())->mapWithKeys(fn ($mm) => [$mm => __('build_goods.mm', ['n' => \App\Support\Display::digits($mm)])])->all(); $more = array_intersect_key((array) __('build_goods.options.kind'), array_flip(UsualGoodsRequest::MORE)); @endphp
<x-layouts.panel :title="__('build_goods.usual.title')">
    <a href="{{ route('panel.build_goods.index') }}" class="btn-link !px-0">← {{ __('build_goods.title') }}</a>
    <h1 class="mb-1 mt-1 text-xl font-semibold sm:text-2xl">{{ __('build_goods.usual.title') }}</h1>
    <p class="mb-4 max-w-2xl text-sm text-gray-600">{{ __('build_goods.usual.help') }}</p>
    <form method="POST" action="{{ route('panel.build_goods.usual.store') }}" class="max-w-3xl space-y-4" novalidate>
        @csrf
        <section class="card space-y-4">
            <x-form.checkboxes name="rods" :label="__('build_goods.usual.rods')" :options="$sizes" :value="[]" />
            <div class="grid gap-4 sm:grid-cols-2">
                <x-form.text name="rod_brand" :label="__('build_goods.usual.rod_brand')" maxlength="40" />
                <x-form.number name="price[rod]" :label="__('build_goods.usual.price.rod')" :decimals="2" />
                <x-form.number name="feet_piece" :label="__('build_goods.usual.bar')" :decimals="3" :help="__('build_goods.usual.bar_help')" />
                <x-form.number name="pieces_bundle" :label="__('build_goods.usual.bundle')" :decimals="0" />
            </div>
            <p class="help !mt-0">{{ __('build_goods.source') }}</p>
        </section>
        <section class="card space-y-4">
            <x-form.checkboxes name="more" :label="__('build_goods.usual.more')" :options="$more" :value="[]" />
            <div class="grid gap-4 sm:grid-cols-2">
                <x-form.text name="cement_brand" :label="__('build_goods.usual.cement_brand')" maxlength="40" />
                <x-form.number name="kg_bag" :label="__('build_goods.fields.kg_bag')" :value="BuildSettings::get('cement_kg_bag')" :decimals="3" :help="__('build_goods.help.kg_bag')" />
                @foreach (UsualGoodsRequest::MORE as $kind)<x-form.number :name="'price['.$kind.']'" :label="__('build_goods.usual.price.'.$kind)" :decimals="2" />@endforeach
            </div>
        </section>
        <button type="submit" class="btn-primary w-full justify-center sm:w-auto">{{ __('build_goods.usual.button') }}</button>
    </form>
</x-layouts.panel>
