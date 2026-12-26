{{-- M62.03 Deliveries (/panel/tailor_deliveries): late, today, tomorrow, and all that is ready. Needs $groups, $money. Added by hand (batch 37). --}}
@php use App\Modules\Ledger\Support\Money; use App\Support\Access\Access; use App\Support\Display; $may = Access::allows('commerce.tailoring.order.create'); @endphp
<x-layouts.panel :title="__('tailor_work.deliveries')">
    @include('tailor_measures::partials.nav', ['at' => 'deliveries'])
    <h1 class="mb-3 text-xl font-semibold sm:text-2xl">{{ __('tailor_work.deliveries') }}</h1>
    @if (collect($groups)->sum('count') === 0)<p class="card max-w-3xl text-gray-600">{{ __('tailor_work.no_deliveries') }}</p>@endif
    <div class="max-w-3xl space-y-5">@foreach ($groups as $key => $group)
        @continue($group['count'] === 0)
        <section><h2 @class(['mb-2 font-semibold', 'text-rose-700' => $key === 'late'])>{{ __('tailor_work.delivery_groups.'.$key) }} ({{ Display::number($group['count']) }})</h2>
            <ul class="card divide-y divide-gray-100 !p-0">@foreach ($group['orders'] as $order)
                @php $here = $order->pieces->where('step', 'done')->count(); $m = $money[(string) $order->getKey()]; @endphp
                <li class="flex items-center justify-between gap-3 px-4 py-3"><a href="{{ route('panel.tailor_orders.show', $order) }}" class="min-w-0"><span class="block font-medium">{{ $order->number() }} · {{ $order->name() }}</span><span class="block text-sm text-gray-600">{{ __('tailor_work.ready_of', ['n' => Display::number($here), 'all' => Display::number($order->pieces->where('step', '!=', 'given')->count())]) }} · {{ Display::date($order->due_on) }}@if ($m['due'] > 0) · {{ __('tailor_orders.left', ['sum' => Money::show($m['due'])]) }}@endif</span></a>
                    @if ($may && $here > 0)<a href="{{ route('panel.tailor_deliveries.give', $order) }}" class="btn-primary shrink-0">{{ __('tailor_orders.show.give') }}</a>@else<span class="shrink-0 text-sm text-gray-600">{{ __('tailor_orders.states.'.$order->state) }}</span>@endif</li>
            @endforeach</ul>@if ($group['count'] > $group['orders']->count())<p class="help">{{ __('tailor_work.more', ['n' => Display::number($group['count'] - $group['orders']->count())]) }}</p>@endif</section>
    @endforeach</div>
</x-layouts.panel>
