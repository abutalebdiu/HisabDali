{{-- M71.01 The money of one order on its page: all, received, left, take, instalments, give back, papers. Only for who sees sums. Needs $order, $money, $papers, $plan, $accounts, $cash, $key. Added by hand (batch 42). --}}
@php
    use App\Modules\FurnitureOrders\Support\FurnitureMoney; use App\Modules\Ledger\Support\Money; use App\Support\Access\Access; use App\Support\Display;
    $row = 'flex justify-between gap-3'; $off = $order->state === 'cancelled'; $boss = Access::allows('commerce.furniture.money.manage'); $by_plan = $plan !== null && $plan->state !== 'ended';
@endphp
<section class="card"><h2 class="font-semibold">{{ __('furniture_orders.money.title') }}</h2><dl class="mt-2 space-y-1">
    @unless ($off)<div class="{{ $row }}"><dt>{{ __('furniture_orders.money.total') }}</dt><dd>{{ Money::show($money['total']) }}</dd></div>@endunless
    <div class="{{ $row }}"><dt>{{ __('furniture_orders.money.paid') }}</dt><dd>{{ Money::show($off ? $money['taken'] : $money['paid']) }}</dd></div>
    @if (! $off && $money['over'] === 0)<div class="{{ $row }} text-base font-semibold"><dt>{{ __('furniture_orders.money.due') }}</dt><dd>{{ Money::show($money['due']) }}</dd></div>@endif
    @foreach (['kept', 'back'] as $k)@if ($money[$k] > 0)<div class="{{ $row }}"><dt>{{ __('furniture_orders.money.'.$k) }}</dt><dd>{{ Money::show($money[$k]) }}</dd></div>@endif @endforeach
    @if ($money['over'] > 0)<div class="{{ $row }} text-base font-semibold"><dt>{{ __('furniture_orders.money.over') }}</dt><dd>{{ Money::show($money['over']) }}</dd></div>@endif</dl>
    @if ($by_plan && Access::allows('commerce.furniture.plan.view'))<a href="{{ route('panel.sale_plans.show', $plan) }}" class="btn-secondary mt-3">{{ __('furniture_orders.money.plan_see') }}</a>
    @elseif ($order->voucher_id !== null && $plan === null && $money['due'] > 0 && Access::allows('commerce.furniture.plan.manage'))<a href="{{ route('panel.sale_plans.create', ['sale' => $order->voucher_id]) }}" class="btn-secondary mt-3">{{ __('furniture_orders.money.plan') }}</a>@endif
</section>
@if (! $off && ! $by_plan && $money['due'] > 0 && Access::allows('commerce.furniture.money.take'))@include('furniture_orders::partials.pay')@endif
@if ($boss && $money['over'] > 0)
    <form method="POST" action="{{ route('panel.furniture_orders.settle', $order) }}" class="card" novalidate>@csrf<input type="hidden" name="form_key" value="{{ $key }}">
        <h2 class="font-semibold">{{ __('furniture_orders.money.over_title') }}</h2><p class="help">{{ __('furniture_orders.money.over_help') }}</p>
        <div class="mt-2 grid grid-cols-2 gap-3"><x-form.number name="back" id="settle_back" :label="__('furniture_orders.fields.back')" :value="FurnitureMoney::plain($money['over'])" /><x-form.select name="account_id" id="settle_account" :label="__('furniture_orders.fields.account_id')" :options="$accounts" :value="$cash" /></div>
        <div class="mt-3 flex flex-wrap gap-2"><button type="submit" class="btn-primary">{{ __('furniture_orders.money.back_save') }}</button><button type="submit" name="stay" value="1" class="btn-secondary">{{ __('furniture_orders.money.keep_save') }}</button></div></form>
@endif
@if ($papers->isNotEmpty() || ($boss && $order->isBilled()))<section class="card text-sm"><h2 class="font-semibold">{{ __('furniture_orders.money.papers') }}</h2><ul class="mt-2 divide-y divide-gray-100">
    @foreach ($papers as $paper)<li class="{{ $row }} py-2"><span>{{ Display::date($paper->voucher_date) }} · {{ __('furniture_orders.money.paper.'.$paper->voucher_type) }} {{ Display::digits((string) $paper->number) }}@if ($paper->status !== 'posted') ({{ __('furniture_orders.money.gone') }})@endif</span><span class="shrink-0">{{ $paper->voucher_type === 'advance_back' ? '- ' : '' }}{{ Money::show((int) $paper->total_paisa) }}</span></li>@endforeach</ul>
    @if ($boss && $order->isBilled())<details class="mt-2" @if ($errors->has('reason')) open @endif><summary class="cursor-pointer text-gray-600">{{ __('furniture_orders.money.unbill') }}</summary><form method="POST" action="{{ route('panel.furniture_orders.unbill', $order) }}" class="mt-2 flex items-end gap-2" novalidate>@csrf<input type="hidden" name="form_key" value="{{ $key }}"><div class="min-w-0 flex-1"><x-form.text name="reason" :label="__('furniture_orders.fields.reason')" maxlength="200" /></div><button type="submit" class="btn-secondary shrink-0">{{ __('furniture_orders.money.unbill_save') }}</button></form></details>@endif</section>
@endif
