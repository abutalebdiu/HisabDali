<div class="rounded-2xl border border-gray-200 bg-white p-6 shadow-sm transition hover:shadow-md">
    @include('site.partials.icon-tile', ['emoji' => $item['icon']])
    <h3 class="mt-4 font-semibold text-gray-900">{{ $item['title'] }}</h3>
    <p class="mt-2 text-sm leading-relaxed text-gray-600">{{ $item['text'] }}</p>
</div>
