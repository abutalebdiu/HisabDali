{{-- M66.03 What the shop is short of for the orders still to deliver, by publisher. Needs $list, $order, $mayBuy, $formats. Written by hand (batch 39). --}}
@php use App\Modules\CoreReports\Support\Fmt; use App\Support\Display; @endphp
<x-layouts.panel :title="__('school_orders.buy.title')">
    <h1 class="mb-4 text-xl font-semibold sm:text-2xl">{{ __('school_orders.buy.title') }}</h1>
    @include('school_orders::partials.nav', ['at' => 'to_buy'])
    <p class="mb-3 text-sm text-gray-600">@if ($order){{ __('school_orders.buy.of', ['number' => $order->number()]) }} <a href="{{ route('panel.school_orders.to_buy') }}" class="text-emerald-700 underline">{{ __('school_orders.buy.all_orders') }}</a>@else{{ __('school_orders.buy.intro') }}@endif</p>
    @include('livestock_books::partials.formats', ['url' => fn (string $f) => route('panel.school_orders.to_buy', array_filter(['order' => $order?->id]) + ['export' => $f])])
    @if ($list['groups'] === [])<p class="card text-gray-600">{{ __('school_orders.buy.nothing') }}</p>@endif
    @foreach ($list['groups'] as $publisher => $goods)
        <section class="card mb-3"><div class="flex flex-wrap items-center justify-between gap-2"><h2 class="font-semibold">{{ $publisher === '' ? __('school_orders.no_publisher') : $publisher }}</h2>@if ($mayBuy)<form method="POST" action="{{ route('panel.school_orders.buy') }}" class="print:hidden">@csrf<input type="hidden" name="publisher" value="{{ $publisher }}">@if ($order)<input type="hidden" name="order" value="{{ $order->id }}">@endif<button type="submit" class="btn-secondary">{{ __('school_orders.buy.button') }}</button></form>@endif</div>
            <ul class="divide-y divide-gray-100 text-sm">@foreach ($goods as $g)<li class="flex justify-between gap-3 py-2.5"><span><span class="font-medium">{{ $g['name'] }}</span><span class="block text-xs text-gray-600">{{ __('school_orders.buy.line', ['need' => Fmt::qty($g['need']), 'have' => Fmt::qty($g['have'])]) }}</span></span><span class="shrink-0 font-semibold">{{ Fmt::qty($g['short'], $g['unit']) }}</span></li>@endforeach</ul></section>
    @endforeach
    @if ($list['enough'] > 0)<p class="text-sm text-gray-600">{{ __('school_orders.buy.enough', ['n' => Display::number($list['enough'])]) }}</p>@endif
</x-layouts.panel>
