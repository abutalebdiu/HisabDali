{{-- M62.02 Orders of a tailor (/panel/tailor_orders?tab=…&q=…). Needs $orders, $money (by order), $words, $tab, $tabs. Added by hand (batch 37). --}}
@php use App\Modules\Ledger\Support\Money; use App\Support\Display; @endphp
<x-layouts.panel :title="__('tailor_orders.title')">
    @include('tailor_measures::partials.nav', ['at' => 'orders'])
    <div class="mb-4 flex flex-wrap items-center justify-between gap-3">
        <h1 class="text-xl font-semibold sm:text-2xl">{{ __('tailor_orders.title') }}</h1>
        @allowed('commerce.tailoring.order.create')<a href="{{ route('panel.tailor_orders.create') }}" class="btn-primary !py-3 text-base">+ {{ __('tailor_orders.new') }}</a>@endallowed
    </div>
    <form method="GET" action="{{ route('panel.tailor_orders.index') }}" class="mb-3 flex max-w-xl gap-2" role="search">
        <input type="search" name="q" value="{{ $words }}" maxlength="60" class="input" placeholder="{{ __('tailor_orders.search') }}" aria-label="{{ __('tailor_orders.search') }}"><button type="submit" class="btn-secondary">{{ __('ui.search') }}</button>
    </form>
    @if ($words !== '')<p class="mb-3 text-sm">{{ __('tailor_orders.found', ['q' => $words]) }} · <a href="{{ route('panel.tailor_orders.index') }}" class="btn-link !px-0">{{ __('ui.clear') }}</a></p>
    @else<nav class="mb-4 flex flex-wrap gap-2 text-sm" aria-label="{{ __('tailor_orders.title') }}">@foreach ($tabs as $one)<a href="{{ route('panel.tailor_orders.index', ['tab' => $one]) }}" @if ($one === $tab) aria-current="page" @endif @class(['rounded-lg px-3 py-1.5', 'bg-gray-800 text-white' => $one === $tab, 'bg-gray-100 text-gray-700' => $one !== $tab])>{{ __('tailor_orders.tabs.'.$one) }}</a>@endforeach</nav>@endif
    @if ($orders->isEmpty())<p class="card max-w-3xl text-gray-600">{{ __('tailor_orders.none') }}</p>
    @else
        <ul class="card max-w-3xl divide-y divide-gray-100 !p-0">@foreach ($orders as $order)
            @php $m = $money[(string) $order->getKey()]; @endphp
            <li><a href="{{ route('panel.tailor_orders.show', $order) }}" class="flex items-start justify-between gap-3 px-4 py-3 hover:bg-gray-50">
                <span class="min-w-0"><span class="block font-medium">{{ $order->number() }} · {{ $order->name() }}</span><span class="block text-sm text-gray-600">{{ $order->lines->map(fn ($l) => $l->label().' × '.Display::number($l->pieces))->implode(', ') }}</span>
                    <span @class(['block text-sm', 'font-medium text-rose-700' => $order->isLate(), 'text-gray-600' => ! $order->isLate()])>{{ __('tailor_orders.due_day', ['day' => Display::date($order->due_on)]) }}@if ($order->urgent) · {{ __('tailor_orders.urgent') }}@endif</span></span>
                <span class="shrink-0 text-right text-sm">@include('tailor_orders::partials.state')@if ($m['due'] > 0)<span class="mt-1 block">{{ __('tailor_orders.left', ['sum' => Money::show($m['due'])]) }}</span>@endif</span></a></li>
        @endforeach</ul>
        <div class="mt-4 max-w-3xl">{{ $orders->links() }}</div>
    @endif
</x-layouts.panel>
