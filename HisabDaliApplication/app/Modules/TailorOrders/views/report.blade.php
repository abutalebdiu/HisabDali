{{-- M62.03 The tailoring in numbers (/panel/tailor_orders/report?by=day|garment|state). Needs what TailorOrderController::report gives. Added by hand (batch 37). --}}
@php use App\Modules\Ledger\Support\Money; use App\Modules\TailorOrders\Support\OrderReport; use App\Support\Display; @endphp
<x-layouts.panel :title="__('tailor_orders.report.title')">
    @include('tailor_measures::partials.nav', ['at' => 'report'])
    @php ob_start(); @endphp
        <div><label for="r_by" class="label">{{ __('tailor_orders.report.by_word') }}</label><select id="r_by" name="by" class="input">@foreach (OrderReport::BY as $key)<option value="{{ $key }}" @selected($by === $key)>{{ __('tailor_orders.report.by.'.$key) }}</option>@endforeach</select></div>
    @php $boxes = ob_get_clean(); @endphp
    @include('reports::partials.frame', ['filters' => $boxes, 'keep' => []])
    <p class="mb-3 text-sm text-gray-600">{{ __('tailor_orders.report.help.'.$by) }}</p>
    @include('reports::partials.table', ['money' => true])
    <section class="card mt-6 max-w-3xl"><h2 class="font-semibold">{{ __('tailor_orders.report.owed') }}: {{ Money::show($owed['sum']) }}</h2>
        @if ($owed['orders'] === [])<p class="text-sm text-gray-600">{{ __('tailor_orders.report.nobody') }}</p>
        @else<ul class="mt-2 divide-y divide-gray-100">@foreach ($owed['orders'] as $one)<li><a href="{{ route('panel.tailor_orders.show', $one['order']) }}" class="flex justify-between gap-3 py-2 hover:bg-gray-50"><span>{{ $one['order']->number() }} · {{ $one['order']->name() }}</span><span class="font-medium">{{ Money::show($one['due']) }}</span></a></li>@endforeach</ul>
            @if ($owed['count'] > count($owed['orders']))<p class="help">{{ __('tailor_orders.report.more', ['n' => Display::number($owed['count'] - count($owed['orders']))]) }}</p>@endif @endif</section>
</x-layouts.panel>
