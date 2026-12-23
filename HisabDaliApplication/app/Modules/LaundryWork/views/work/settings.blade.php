{{-- M43.03 Which steps the laundry uses, in which order, and when clothes count as not collected. Needs $steps, $days, $months. Added by hand (batch 27). --}}
@php use App\Modules\LaundryWork\Support\WorkSteps; $place = array_flip($steps); @endphp
<x-layouts.panel :title="__('laundry_work.nav.settings')">
    <h1 class="text-xl font-semibold sm:text-2xl">{{ __('laundry_work.nav.settings') }}</h1>
    <p class="mb-3 mt-1 max-w-3xl text-sm text-gray-600">{{ __('laundry_work.settings.help') }}</p>
    @include('laundry_work::partials.nav', ['at' => 'settings'])
    <form method="POST" action="{{ route('panel.laundry_work.settings.save') }}" class="card max-w-lg space-y-3" novalidate>
        @csrf @method('PUT')
        @foreach (WorkSteps::ALL as $step)<x-form.number :name="'steps['.$step.']'" :label="WorkSteps::label($step)" :value="isset($place[$step]) ? $place[$step] + 1 : null" :decimals="0" maxlength="1" class="!w-24" />@endforeach
        @error('steps')<p class="error">{{ $message }}</p>@enderror
        <x-form.number name="uncollected_days" :label="__('laundry_work.fields.uncollected_days')" :value="$days" :decimals="0" class="!w-24" required />
        <x-form.number name="trip_keep_months" :label="__('laundry_work.fields.trip_keep_months')" :value="$months" :decimals="0" class="!w-24" required />
        <button type="submit" class="btn-primary">{{ __('laundry_work.settings.save') }}</button>
    </form>
</x-layouts.panel>
