{{-- M71.01 What an order cost and what is left, read from the ledger; only with commerce.furniture.cost.view. Needs $order, $result (OrderBook::results). Added by hand (batch 42). --}}
@php use App\Modules\Ledger\Support\Money; use App\Support\Access\Access; use App\Support\Display; $row = 'flex justify-between gap-3'; @endphp
<section class="card text-sm"><h2 class="text-base font-semibold">{{ __('furniture_orders.result.title') }}</h2><dl class="mt-2 space-y-1">
    <div class="{{ $row }}"><dt>{{ __('furniture_orders.result.price') }}</dt><dd>{{ Money::signed($result['price']) }}</dd></div>
    @foreach (['goods', 'wages', 'open', 'others'] as $k)@if ($result[$k] !== 0)<div class="{{ $row }}"><dt>{{ __('furniture_orders.result.'.$k) }}</dt><dd>{{ Money::signed($result[$k]) }}</dd></div>@endif @endforeach
    <div class="{{ $row }} border-t border-gray-200 pt-1"><dt>{{ __('furniture_orders.result.cost') }}</dt><dd>{{ Money::signed($result['cost']) }}</dd></div>
    <div class="{{ $row }} text-base font-semibold"><dt>{{ __('furniture_orders.result.left') }}</dt><dd>{{ Money::signed($result['left']) }}</dd></div></dl>
    @if ($result['unrated'] > 0)<p class="mt-2">{{ __('furniture_orders.result.unrated', ['n' => Display::number($result['unrated'])]) }}</p>@endif
    @unless ($result['final'] || $order->state === 'cancelled')<p class="help">{{ __('furniture_orders.result.not_final') }}</p>@endunless<p class="help">{{ __('furniture_orders.result.shared') }}</p>
    @if ($order->state !== 'cancelled' && Access::allows('core.ledger.expense.create'))<a href="{{ route('panel.expenses.create', ['operation' => $order->operation_id]) }}" class="btn-link !px-0">{{ __('furniture_orders.result.add') }}</a>@endif</section>
