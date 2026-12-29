{{-- M78.02 Who treats, and a few words under the paper. Needs $set. Added by hand (batch 45). --}}
<x-layouts.panel :title="__('vet_visits.settings.title')">
    <a href="{{ route('panel.vet_fees.index') }}" class="btn-link !px-0">← {{ __('vet_visits.nav.fees') }}</a>
    <h1 class="mb-4 text-xl font-semibold sm:text-2xl">{{ __('vet_visits.settings.title') }}</h1>
    <form method="POST" action="{{ route('panel.vet_visits.settings.save') }}" class="card max-w-2xl space-y-4" novalidate>@csrf @method('PUT')
        <x-form.text name="vet_name" :label="__('vet_visits.fields.vet_name')" :value="$set['vet_name']" maxlength="80" :help="__('vet_visits.help.vet_name')" />
        <x-form.text name="vet_reg" :label="__('vet_visits.fields.vet_reg')" :value="$set['vet_reg']" maxlength="40" :help="__('vet_visits.help.vet_reg')" />
        <x-form.textarea name="paper_words" :label="__('vet_visits.fields.paper_words')" :value="$set['paper_words']" maxlength="300" :help="__('vet_visits.help.paper_words')" />
        <button type="submit" class="btn-primary">{{ __('ui.save') }}</button>
    </form>
</x-layouts.panel>
