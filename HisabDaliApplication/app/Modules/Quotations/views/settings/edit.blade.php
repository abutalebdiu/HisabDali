{{--
    M12.07 The owner's quotation settings: days a new quotation stays valid
    and the terms it starts with. Written by hand (a settings page, not a CRUD).
--}}
@php use App\Support\Display; @endphp
<x-layouts.panel :title="__('quotations.settings.title')">
    <h1 class="text-xl sm:text-2xl font-semibold mb-3">{{ __('quotations.settings.title') }}</h1>

    @include('quotations::partials.nav')

    <form method="POST" action="{{ route('panel.quotations.settings_update') }}" class="space-y-4 max-w-2xl" novalidate>
        @csrf
        @method('PUT')

        <section class="card space-y-3">
            <x-form.number name="valid_days" :label="__('quotations.settings.valid_days')" :value="old('valid_days', $validDays)" :decimals="0" required :help="__('quotations.settings.valid_days_help', ['min' => Display::number($range[0]), 'max' => Display::number($range[1])])" />
            <x-form.textarea name="terms" :label="__('quotations.settings.terms')" :value="old('terms', $terms)" maxlength="{{ $termsMax }}" rows="5" :help="__('quotations.settings.terms_help')" />
        </section>

        <div class="flex gap-2">
            <button type="submit" class="btn-primary">{{ __('ui.save') }}</button>
        </div>
    </form>
</x-layouts.panel>
