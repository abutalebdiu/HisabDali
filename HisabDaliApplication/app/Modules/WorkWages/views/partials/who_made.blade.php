{{-- M70.03 "কে কে বানিয়েছেন" inside the form of what was made (factory_orders::made); nothing while HR is off or has nobody. Added by hand (batch 42). --}}
@php $wb = \App\Support\Access\CurrentBusiness::get(); $names = \App\Modules\WorkWages\Support\People::options($wb, 'factory'); @endphp
@if ($names !== [])
    <section class="card space-y-3"><h2 class="font-semibold">{{ __('work_wages.makers.title') }}</h2><p class="text-sm text-gray-600">{{ __('work_wages.makers.help') }}</p>
        @include('work_wages::partials.people_fields', ['names' => $names, 'steps' => \App\Modules\WorkWages\Support\Works::steps($wb, 'factory'), 'trade' => 'factory', 'rows' => 2])</section>
@endif
