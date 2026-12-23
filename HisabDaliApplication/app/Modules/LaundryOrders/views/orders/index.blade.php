{{-- M43.01 Orders of a laundry (/panel/laundry_orders?tab=…&q=…). Needs $orders, $words, $tab, $tabs, $any. Added by hand (batch 27). --}}
<x-layouts.panel :title="__('laundry_orders.title')">
    <div class="mb-4 flex flex-wrap items-center justify-between gap-3">
        <h1 class="text-xl font-semibold sm:text-2xl">{{ __('laundry_orders.title') }}</h1>
        @allowed('service.laundry.order.create')<a href="{{ route('panel.laundry_orders.create') }}" class="btn-primary !py-3 text-base">+ {{ __('laundry_orders.new') }}</a>@endallowed
    </div>
    <form method="GET" action="{{ route('panel.laundry_orders.index') }}" class="mb-3 flex max-w-xl gap-2" role="search">
        <input type="search" name="q" value="{{ $words }}" maxlength="60" class="input" placeholder="{{ __('laundry_orders.search') }}" aria-label="{{ __('laundry_orders.search') }}"><button type="submit" class="btn-secondary">{{ __('ui.search') }}</button>
    </form>
    @if ($words !== '')
        <p class="mb-3 text-sm">{{ __('laundry_orders.found', ['q' => $words]) }} · <a href="{{ route('panel.laundry_orders.index') }}" class="btn-link !px-0">{{ __('ui.clear') }}</a></p>
    @else
        <nav class="mb-4 flex flex-wrap gap-2 text-sm" aria-label="{{ __('laundry_orders.title') }}">@foreach ($tabs as $one)<a href="{{ route('panel.laundry_orders.index', ['tab' => $one]) }}" @if ($one === $tab) aria-current="page" @endif @class(['rounded-full border px-3 py-1.5', 'border-emerald-600 bg-emerald-50 text-emerald-800 font-medium' => $one === $tab, 'border-gray-200 bg-white text-gray-600 hover:bg-gray-50' => $one !== $tab])>{{ __('laundry_orders.tabs.'.$one) }}</a>@endforeach</nav>
    @endif
    @if ($orders->isEmpty())
        <p class="card text-gray-600">{{ __($any ? 'laundry_orders.none' : 'laundry_orders.none_yet') }}</p>
    @else
        <ul class="card max-w-3xl divide-y divide-gray-100 !p-0">@foreach ($orders as $order)@include('laundry_orders::partials.item')@endforeach</ul>
        <div class="mt-4">{{ $orders->links() }}</div>
    @endif
</x-layouts.panel>
