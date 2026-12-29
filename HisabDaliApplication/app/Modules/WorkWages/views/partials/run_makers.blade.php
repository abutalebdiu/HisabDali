{{-- M70.03 On the page of a production order, under one run: who made it and the way to write it. Needs $run (FactoryRun), $who (RunMakers::of all runs of the order). Added by hand (batch 42). --}}
@php
    use App\Support\Access\Access;
    $mine = $who[(string) $run->getKey()] ?? collect(); $mayWho = Access::allows('commerce.factory.order.record') || Access::allows('commerce.factory.wage.manage');
@endphp
@if ($run->isDone() && $run->goodMilli() > 0)
    <span class="block text-sm text-gray-600">@if ($mine->isNotEmpty()){{ $mine->map(fn ($e) => implode(', ', array_filter([$e->party?->name, $e->step])).' ('.$e->howMuch().')')->implode(' · ') }}@endif
        @if ($mayWho && ($mine->isNotEmpty() || \App\Modules\WorkWages\Support\People::hrOn(\App\Support\Access\CurrentBusiness::get())))<a href="{{ route('panel.factory_wages.makers', $run) }}" class="underline">{{ __($mine->isEmpty() ? 'work_wages.makers.write' : 'work_wages.buttons.who') }}</a>@endif</span>
    @if ($mine->contains(fn ($e) => $e->isReckoned()))<span class="block text-xs text-gray-500">{{ __('work_wages.makers.locked') }}</span>@endif
@endif
