{{-- M50.02 A new single due. Needs $rows, $today, $key, $title, $fund. Added by hand (batch 31). --}}
<x-layouts.panel :title="__('flat_charges.levies.new')">
    <h1 class="mb-3 text-xl font-semibold sm:text-2xl">{{ __('flat_charges.levies.new') }}</h1>
    @include('flat_charges::partials.nav')
    @if ($rows->isEmpty())<p class="card max-w-3xl text-gray-600">{{ __('flat_charges.none_yet') }}</p>@else
        <form method="POST" action="{{ route('panel.flat_charges.levies.store') }}" class="max-w-3xl space-y-4" novalidate>@csrf <input type="hidden" name="form_key" value="{{ old('form_key', $key) }}">
            <div class="card grid gap-4 sm:grid-cols-2"><x-form.text name="title" :label="__('flat_charges.fields.title')" :value="$title" :help="__('flat_charges.levies.title_help')" maxlength="100" required list="levy_words" /><datalist id="levy_words">@foreach (__('flat_charges.levies.suggest') as $s)<option value="{{ $s }}"></option>@endforeach</datalist>
                <x-form.date name="day" :label="__('flat_charges.fields.day')" :value="$today" :help="__('flat_charges.levies.day_help')" required />
                @include('funds::partials.pick', ['selected' => $fund, 'help' => __('flat_charges.levies.fund_help')])</div>
            @include('flat_charges::partials.pick', ['ways' => __('flat_charges.levies.ways'), 'way' => 'equal', 'words' => 'flat_charges.levies', 'sums' => ['charge' => null, 'rate' => null]])
            <button type="submit" class="btn-primary !px-6 !py-3 !text-base">{{ __('flat_charges.levies.button') }}</button>
        </form>
    @endif
</x-layouts.panel>
