{{-- M77.03 What was agreed with referring doctors: one short form and the list, so written by hand (batch 45). Needs what ReferralController::rates gives. --}}
@php use App\Support\Display; @endphp
<x-layouts.panel :title="__('diag_referrers.rates.title')">
    <a href="{{ route('panel.diag_referrers.index') }}" class="btn-link !px-0">← {{ __('diag_referrers.title') }}</a>
    <h1 class="mt-1 text-xl font-semibold sm:text-2xl">{{ __('diag_referrers.rates.title') }}</h1>
    <p class="mb-3 mt-1 max-w-2xl text-sm text-gray-600">{{ __('diag_referrers.rates.intro') }}</p>
    <div class="mb-4 max-w-3xl rounded-lg bg-amber-50 px-3 py-2 text-sm text-amber-900">@include('diag_referrers::partials.sources')</div>
    @if (! $open)<p class="card mb-4 max-w-3xl text-sm text-gray-700">{{ __('diag_referrers.gate.shut_now') }}</p>
    @elseif ($mayManage)
        <form method="POST" action="{{ route('panel.diag_referrers.rates.add') }}" class="card mb-4 max-w-3xl space-y-4" novalidate>@csrf
            <div class="grid gap-4 sm:grid-cols-2"><x-form.select name="referrer_id" :label="__('diag_referrers.fields.referrer_id')" :options="$doctors" /><x-form.select name="tests" :label="__('diag_referrers.fields.tests')" :options="$tests" /></div>
            @include('dairy_cows::partials.radios', ['name' => 'how', 'label' => __('diag_referrers.fields.how'), 'options' => (array) __('diag_referrers.rates.how'), 'value' => 'percent', 'required' => true])
            <div class="grid gap-4 sm:grid-cols-3"><x-form.number name="percent" :label="__('diag_referrers.fields.percent')" :decimals="2" /><x-form.number name="each" :label="__('diag_referrers.fields.each')" :decimals="2" /><x-form.date name="starts_on" :label="__('diag_referrers.fields.starts_on')" :value="$today" required /></div>
            <button type="submit" class="btn-primary">{{ __('ui.save') }}</button></form>
    @endif
    @if ($rates->isEmpty())<p class="card max-w-3xl text-gray-600">{{ __('diag_referrers.rates.none') }}</p>
    @else<ul class="card max-w-3xl divide-y divide-gray-100 !py-1 text-sm">@foreach ($rates as $r)<li class="flex items-start justify-between gap-3 py-2.5"><span class="min-w-0"><span class="block font-medium">{{ $r->referrer?->name ?? __('diag_referrers.rates.all_doctors') }}</span><span class="block text-gray-600">{{ $r->forLabel() }} · {{ __('diag_referrers.rates.from', ['day' => Display::date($r->starts_on)]) }}</span></span>
        <span class="shrink-0 text-right"><span class="block font-semibold">{{ $r->rateLabel() }}</span>@if ($mayManage)<form method="POST" action="{{ route('panel.diag_referrers.rates.remove', $r) }}">@csrf @method('DELETE')<button type="submit" class="btn-link !px-0 !py-0">{{ __('diag_referrers.rates.remove') }}</button></form>@endif</span></li>@endforeach</ul>@endif
</x-layouts.panel>
