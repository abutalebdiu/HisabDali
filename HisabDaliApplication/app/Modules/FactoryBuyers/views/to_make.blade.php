{{-- M70.05 "কী কী বানাতে হবে": over all open orders by product. Needs $rows (BuyerBook::toMake), $formats. Written by hand (batch 42). --}}
@php use App\Modules\CoreReports\Support\Fmt; use App\Support\Display; @endphp
<x-layouts.panel :title="__('factory_buyers.nav.to_make')">
    <h1 class="mb-4 text-xl font-semibold sm:text-2xl">{{ __('factory_buyers.nav.to_make') }}</h1>
    @include('factory_buyers::partials.nav', ['at' => 'to_make'])
    @include('livestock_books::partials.formats', ['url' => fn (string $f) => route('panel.factory_buyers.to_make', ['export' => $f])])
    @if ($rows === [])<p class="card max-w-2xl text-gray-600">{{ __('factory_buyers.to_make.none') }}</p>@else
        <ul class="card max-w-2xl divide-y divide-gray-100 !py-1">@foreach ($rows as $r)<li class="py-3"><div class="flex items-start justify-between gap-3"><span class="min-w-0"><span class="font-medium">{{ $r['name'] }}</span><span class="block text-xs text-gray-600">{{ __('factory_buyers.to_make.orders', ['n' => Display::number($r['orders']), 'day' => Fmt::date($r['first'])]) }}@unless ($r['own']) · {{ __('factory_buyers.make.not_own') }}@endunless</span></span>
            <span @class(['shrink-0 text-right font-semibold', 'text-amber-800' => $r['short'] > 0, 'text-emerald-800' => $r['short'] === 0])>{{ $r['short'] > 0 ? __('factory_buyers.to_make.short', ['n' => Fmt::qty($r['short'], $r['unit'])]) : __('factory_buyers.to_make.enough') }}@if ($r['short'] > 0 && $r['own'])@allowed('commerce.factory.order.record')<a class="block text-sm font-normal underline" href="{{ route('panel.factory_orders.create', ['item' => $r['item_id']]) }}">{{ __('factory_buyers.to_make.order') }}</a>@endallowed @endif</span></div>
            <dl class="mt-1 flex flex-wrap gap-x-4 gap-y-1 text-xs">@foreach (['ordered', 'given', 'store', 'making'] as $k)<div><dt class="inline text-gray-600">{{ __('factory_buyers.line.'.$k) }}</dt> <dd class="inline font-semibold">{{ Fmt::qty($r[$k], $r['unit']) }}</dd></div>@endforeach</dl></li>@endforeach</ul>
        <p class="help max-w-2xl">{{ __('factory_buyers.to_make.help') }}</p>
    @endif
</x-layouts.panel>
