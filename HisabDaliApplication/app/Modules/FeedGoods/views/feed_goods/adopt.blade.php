{{-- M60.01 A product the shop has already becomes a feed or medicine. Needs $feedGood, $items, $item, $suppliers. Written by hand (batch 36). --}}
<x-layouts.panel :title="\App\Modules\FeedGoods\Support\ClinicWords::say('feed_goods.adopt')">
    <a href="{{ route('panel.feed_goods.index') }}" class="btn-link !px-0">← {{ \App\Modules\FeedGoods\Support\ClinicWords::say('feed_goods.title') }}</a>
    <h1 class="mb-1 mt-1 text-xl font-semibold sm:text-2xl">{{ \App\Modules\FeedGoods\Support\ClinicWords::say('feed_goods.adopt') }}</h1>
    <p class="mb-4 max-w-2xl text-sm text-gray-600">{{ __('feed_goods.adopt_help') }}</p>
    @if ($items === [])
        <p class="card text-gray-600">{{ __('feed_goods.adopt_none') }}</p>
    @else
        <form method="POST" action="{{ route('panel.feed_goods.adopt.store') }}" class="card max-w-3xl space-y-4" novalidate>
            @csrf
            <x-form.select name="item_id" :label="\App\Modules\FeedGoods\Support\ClinicWords::say('feed_goods.fields.item_id')" :options="$items" :value="$item" required />
            @include('feed_goods::feed_goods._form')
            <button type="submit" class="btn-primary">{{ __('ui.save') }}</button>
        </form>
    @endif
</x-layouts.panel>
