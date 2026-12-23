{{-- M46.03 On the page of a job: what went out, a form for the next part, the slip. What is owed only for who may see money. Needs $job. Added by hand (batch 29). --}}
@php
    use App\Modules\Ledger\Support\Money; use App\Modules\PressDeliveries\Support\Deliveries; use App\Modules\PressRates\Support\PressSettings; use App\Support\Access\{Access, CurrentBusiness}; use App\Support\Display;
    $all = Deliveries::of($job); $sum = Deliveries::figures($job); $may = Access::allows('service.press.delivery.create') && $job->isOpen(); $undo = Access::allows('service.press.delivery.manage'); $f = fn (string $k) => __('press_deliveries.fields.'.$k);
    $owed = $may && Access::allows('service.press.estimate.view') ? (int) Deliveries::owed($job) : 0; $ask = $owed > 0 && PressSettings::of(CurrentBusiness::get())['ask_due'];
    $wrong = $errors->hasAny(['given_on', 'pieces', 'packets', 'way', 'taken_by', 'courier_no', 'place', 'note', 'over_yes', 'due_yes']); $ready = $job->state === 'ready';
@endphp
@if ($all->isNotEmpty() || $may)
<section class="card mb-4 max-w-3xl" id="delivery"><h2 class="font-semibold">{{ __('press_deliveries.title') }}</h2>
    @if ($sum['count'] > 0)<p class="mt-1 text-sm">{{ __('press_deliveries.sum', ['given' => Display::number($sum['given']), 'all' => Display::number($job->quantity)]) }}@if ($sum['left'] > 0 && ! $sum['all']) · <strong>{{ __('press_deliveries.left', ['n' => Display::number($sum['left'])]) }}</strong>@endif</p>@endif
    @if ($all->isNotEmpty())<ul class="mt-1 divide-y divide-gray-100">@foreach ($all as $one)<li class="py-2 text-sm"><p @class(['text-gray-500 line-through' => $one->cancelled_at])><strong>{{ $one->label() }}</strong> · {{ Display::date($one->given_on) }} · {{ __('press_estimates.pieces', ['n' => Display::number($one->pieces)]) }}@if ($one->packets) · {{ __('press_deliveries.packets', ['n' => Display::number($one->packets)]) }}@endif</p>
        <p class="text-gray-700">{{ implode(' · ', array_filter([__('press_deliveries.ways.'.$one->way), $one->taken_by, $one->courier_no, $one->place, $one->note, $one->last ? __('press_deliveries.was_last') : null])) }}</p>
        @if ($one->cancelled_at)<p class="text-amber-900">{{ __('press_deliveries.taken_back', ['why' => $one->cancel_reason]) }}</p>
        @else<div class="mt-1 flex flex-wrap items-start gap-3"><a href="{{ route('panel.press_deliveries.slip', $one) }}" class="btn-secondary" target="_blank" rel="noopener">{{ __('press_deliveries.slip.open') }}</a>
            @if ($undo)<details @if ($errors->has('back_reason')) open @endif><summary class="cursor-pointer py-2 text-red-700">{{ __('press_deliveries.back') }}</summary><form method="POST" action="{{ route('panel.press_deliveries.back', $one) }}" class="mt-2 max-w-md space-y-2" novalidate>@csrf<x-form.text name="back_reason" :id="'reason_'.$one->getKey()" :label="__('press_jobs.reason')" maxlength="200" required /><button type="submit" class="btn-danger">{{ __('press_deliveries.back') }}</button></form></details>@endif</div>@endif</li>@endforeach</ul>@endif
    @if ($may)
        <details class="mt-3" @if ($wrong) open @endif><summary class="{{ $ready ? 'btn-primary !py-3 text-base' : 'btn-secondary' }} cursor-pointer">{{ __('press_deliveries.add') }}</summary>
            <form method="POST" action="{{ route('panel.press_deliveries.store', $job) }}" class="mt-3 grid gap-3 sm:grid-cols-2" novalidate>@csrf<input type="hidden" name="form_key" value="{{ $wrong ? old('form_key') : \Illuminate\Support\Str::uuid() }}">
                <x-form.number name="pieces" :decimals="0" :label="$f('pieces')" :value="$sum['left'] ?: null" required /><x-form.number name="packets" :decimals="0" :label="$f('packets')" />
                <x-form.select name="way" :label="$f('way')" value="customer" :options="__('press_deliveries.ways')" required /><x-form.text name="taken_by" :label="$f('taken_by')" maxlength="100" />
                <x-form.date name="given_on" :label="$f('given_on')" :value="PressSettings::today()" required /><x-form.text name="courier_no" :label="$f('courier_no')" maxlength="80" :help="__('press_deliveries.help.courier_no')" />
                <x-form.text name="place" :label="$f('place')" maxlength="200" /><x-form.text name="note" :label="$f('note')" maxlength="300" />
                <x-form.checkbox name="last" :label="$f('last')" :help="__('press_deliveries.help.last')" />
                @if ($errors->has('over_yes') || old('over_yes'))<div class="rounded-lg border border-amber-300 bg-amber-50 px-3 pb-3"><x-form.checkbox name="over_yes" :label="$f('over_yes')" /></div>@endif
                @if ($owed > 0)<div class="rounded-lg border border-amber-300 bg-amber-50 p-3 sm:col-span-2"><p class="text-sm text-amber-900">{{ __($job->liveQuotation() ? 'press_deliveries.owed' : 'press_deliveries.owed_no_bill', ['sum' => Money::show($owed)]) }}</p>@if ($ask)<x-form.checkbox name="due_yes" :label="$f('due_yes')" />@endif</div>@endif
                <div class="sm:col-span-2"><button type="submit" class="btn-primary !py-3 text-base">{{ __('press_deliveries.save') }}</button></div></form></details>
    @endif
</section>
@endif
