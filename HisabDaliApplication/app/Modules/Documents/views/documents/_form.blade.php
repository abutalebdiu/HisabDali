{{--
    M34.01 Document details (shared by add and edit). The files box is on
    the add page only: a stored file is never replaced (FR-M34.01-06).
    Batch 11: the catalog's note and usual end date for the chosen type.
--}}
<div class="grid gap-4 sm:grid-cols-2">
    <x-form.select name="kind" :label="__('documents.fields.kind')" :options="$kinds" :value="$document->kind" required />
    <x-form.text name="title" :label="__('documents.fields.title')" :value="$document->title" maxlength="100" :help="__('documents.help.title')" />
    {{-- The number of a traveller's paper is kept with the traveller, encrypted (M44.02, batch 27). --}}
    @if (($owner ?? null) instanceof \App\Modules\Travellers\Models\Traveller)<p class="help self-center">{{ __('documents.sealed_no_number') }}</p>
    @else<x-form.text name="number" :label="__('documents.fields.number')" :value="$document->number" maxlength="60" :help="__('documents.help.number')" />@endif
    <x-form.date name="taken_on" :label="__('documents.fields.taken_on')" :value="$document->taken_on?->format('Y-m-d')" />
    <x-form.date name="expires_on" :label="__('documents.fields.expires_on')" :value="$document->expires_on?->format('Y-m-d')" :help="__('documents.help.expires_on')" />
    <div class="sm:col-span-2">
        <x-form.textarea name="notes" :label="__('documents.fields.notes')" :value="$document->notes" maxlength="500" rows="2" />
    </div>
    <p class="help sm:col-span-2">{{ __('documents.identity.help') }}</p>
    <div class="sm:col-span-2">
        @include('documents::partials.type_hints', ['hints' => \App\Modules\Documents\Support\DocumentTypes::hints($kinds)])
    </div>
</div>
