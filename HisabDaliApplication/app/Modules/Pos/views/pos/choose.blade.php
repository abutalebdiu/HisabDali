{{--
    M14.01 Pick the shop / branch to sell at, when the person may sell at
    more than one and has not used one yet. Written by hand (batch 9).
    Needs: $outlets.
--}}
<x-layouts.panel :title="__('pos.title')">
    <h1 class="text-xl sm:text-2xl font-semibold mb-1">{{ __('pos.choose_title') }}</h1>
    <p class="text-sm text-gray-600 mb-4 max-w-2xl">{{ __('pos.choose_intro') }}</p>

    @if ($outlets->isEmpty())
        <p class="card text-gray-600">{{ __('pos.no_outlet') }}</p>
    @else
        <div class="grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
            @foreach ($outlets as $outlet)
                <a href="{{ route('panel.pos.screen', $outlet) }}" class="card block hover:border-emerald-500">
                    <span class="font-semibold">{{ $outlet->name }}</span>
                    @if ($outlet->address)<span class="block text-sm text-gray-500">{{ $outlet->address }}</span>@endif
                    <span class="block text-xs text-gray-500 mt-1">{{ __('outlets.options.price_kind.'.$outlet->price_kind) }}</span>
                </a>
            @endforeach
        </div>
    @endif

    @allowed('commerce.pos.outlet.view')
    <p class="mt-4"><a href="{{ route('panel.outlets.index') }}" class="btn-link !px-0">{{ __('outlets.title') }} →</a></p>
    @endallowed
</x-layouts.panel>
