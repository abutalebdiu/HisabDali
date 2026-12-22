{{-- M38.01 The first target of a driver on a vehicle, with its weekdays (/panel/daily_targets/create?duty=…). Needs $duty, $label, $today. Added by hand (batch 21). --}}
<x-layouts.panel :title="__('daily_targets.new')">
    <a href="{{ route('panel.daily_targets.index') }}" class="btn-link !px-0">← {{ __('daily_targets.title') }}</a>
    <h1 class="mt-1 text-xl font-semibold sm:text-2xl">{{ $duty->driver->displayName() }}</h1>
    <p class="mb-4 text-sm text-gray-600">{{ $label }}@if ($duty->shift !== 'full') · {{ __('daily_deposits.shifts.'.$duty->shift) }}@endif</p>
    <form method="POST" action="{{ route('panel.daily_targets.store_one') }}" class="card max-w-3xl space-y-4" novalidate>
        @csrf
        <input type="hidden" name="duty" value="{{ $duty->id }}">
        @include('daily_deposits::targets._form', ['mode' => 'fixed', 'amount' => null, 'days' => \App\Modules\Operations\Support\ScheduleRules::WEEKDAYS, 'from' => max($today, $duty->from_on->toDateString())])
        <button type="submit" class="btn-primary">{{ __('ui.save') }}</button>
    </form>
</x-layouts.panel>
