{{-- M40.02 Days of a page. Needs $period, $action (url), and optional $keep (name => value of hidden fields). Added by hand (batch 25). --}}
@php $today = now('Asia/Dhaka')->toDateString(); @endphp
<form method="GET" action="{{ $action }}" class="card mb-3 grid grid-cols-2 gap-3 !p-3 sm:grid-cols-4 print:hidden">
    <input type="hidden" name="period" value="custom">@foreach (array_filter($keep ?? []) as $name => $value)<input type="hidden" name="{{ $name }}" value="{{ $value }}">@endforeach
    <x-form.date name="from" :label="__('reports.from')" :value="$period->from->toDateString()" :max="$today" />
    <x-form.date name="to" :label="__('reports.to')" :value="$period->to->toDateString()" :max="$today" />
    <div class="col-span-2 flex items-end sm:col-span-1"><button type="submit" class="btn-secondary w-full">{{ __('fuel_logs.show') }}</button></div>
</form>
<p class="mb-3 text-sm text-gray-600">{{ $period->label() }}</p>
