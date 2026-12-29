{{-- M70.02 "কত তৈরি হলো" from the first page: choose the order. Needs $orders, $made (by order id). Added by hand (batch 41). --}}
@php use App\Modules\Stock\Support\Num; use App\Support\Display; $q = fn (int $milli) => Display::quantity(Num::format($milli, 3)); @endphp
<x-layouts.panel :title="__('factory_orders.write_made')">
    <a href="{{ route('panel.factory_orders.index') }}" class="btn-link !px-0">← {{ __('factory_orders.title') }}</a>
    <h1 class="mt-1 text-xl font-semibold sm:text-2xl">{{ __('factory_orders.write_made') }}</h1>
    <p class="mb-3 text-sm text-gray-600">{{ __('factory_orders.pick') }}</p>
    <ul class="card max-w-3xl divide-y divide-gray-100 !p-0">
        @foreach ($orders as $o)
            <li><a href="{{ route('panel.factory_orders.made', $o) }}" class="flex items-start justify-between gap-3 px-4 py-3 hover:bg-gray-50"><span class="min-w-0"><span class="font-medium">{{ $o->item->name }}</span><span class="block text-sm text-gray-600">{{ implode(' · ', array_filter([Display::digits((string) $o->operation->code), $o->for_whom])) }}</span></span>
                <span class="shrink-0 text-right text-sm">{{ __('factory_orders.made_line', ['all' => $q($o->milli()).' '.$o->item->unitSymbol(), 'good' => $q($made[(string) $o->id]['good'] ?? 0), 'left' => $q(max(0, $o->milli() - ($made[(string) $o->id]['good'] ?? 0)))]) }}</span></a></li>
        @endforeach
    </ul>
</x-layouts.panel>
