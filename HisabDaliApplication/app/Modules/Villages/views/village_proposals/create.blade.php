{{--
    M03.07 Propose a village (panel, PG-A12 "আমার গ্রাম নেই"). Added by hand (the generated
    form moved to the panel): district → upazila → union drop-downs from the location tables
    (M03.06, starting at the business's own area, M03.10), the villages already in the chosen
    union ("এটা কি আপনার গ্রাম?"), the name, and an optional GPS button (M03.08).
--}}
@php
    use App\Support\Display;
@endphp

<x-layouts.panel :title="__('villages.new')">
    <a href="{{ route('panel.village_proposals.index') }}" class="text-sm text-emerald-700 hover:underline">← {{ __('villages.panel_title') }}</a>
    <h1 class="text-xl sm:text-2xl font-semibold mt-2 mb-1">{{ __('villages.new') }}</h1>
    <p class="text-sm text-gray-600 mb-4 max-w-2xl">{{ __('villages.form_intro') }}</p>

    <form method="POST" action="{{ route('panel.village_proposals.store') }}" class="card max-w-3xl" novalidate>
        @csrf
        <div class="grid gap-4 sm:grid-cols-2">
            @include('locations::partials.picker', [
                'apiRoute' => 'panel.locations.api_children',
                'district' => $district,
                'upazila' => $upazila,
                'union' => $union,
                'unionField' => 'union_id',
                'villagesBox' => true,
            ])
            <x-form.select name="type" :label="__('villages.fields.type')" :value="$proposal->type" required :options="__('villages.options.type')" :help="__('villages.help.type')" />
            <x-form.text name="name_bn" :label="__('villages.fields.name_bn')" :value="$proposal->name_bn" required maxlength="100" :help="__('villages.help.name_bn')" />
            <x-form.text name="name_en" :label="__('villages.fields.name_en')" :value="$proposal->name_en" maxlength="100" />
            <div class="sm:col-span-2">
                @include('site.partials.gps-button')
            </div>
        </div>
        <p class="mt-4 text-xs text-gray-500">{{ __('villages.limit_note', ['count' => Display::number(config('hisabdali.villages.daily_limit'))]) }}</p>

        <div class="flex gap-2 mt-6">
            <button type="submit" class="btn-primary">{{ __('villages.send') }}</button>
            <a href="{{ route('panel.village_proposals.index') }}" class="btn-secondary">{{ __('ui.cancel') }}</a>
        </div>
    </form>
</x-layouts.panel>
