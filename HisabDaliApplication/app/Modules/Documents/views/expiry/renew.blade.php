{{--
    M34.02 "নবায়ন করুন": the new paper that takes the place of an old one.
    The record and the type stay; the old paper is kept as history.
    Added by hand (batch 11).
--}}
@php
    use App\Support\Display;
    use App\Modules\Documents\Support\DocumentOwners;
    use App\Modules\Documents\Support\DocumentTypes;

    $maxMb = Display::number((string) round(config('hisabdali.documents.max_kb') / 1024));
    $accept = collect(config('hisabdali.documents.mimes'))->map(fn ($e) => '.'.$e)->implode(',');
    $kind = (string) $document->kind;
@endphp

<x-layouts.panel :title="__('documents.expiry.renew_title', ['title' => $document->displayTitle()])">
    <a href="{{ route('panel.documents.show', $document) }}" class="btn-link !px-0">← {{ $document->displayTitle() }}</a>
    <h1 class="text-xl sm:text-2xl font-semibold mt-2">{{ __('documents.expiry.renew_title', ['title' => $document->displayTitle()]) }}</h1>
    <p class="text-sm text-gray-600 mt-1 max-w-2xl">{{ __('documents.expiry.renew_help') }}</p>

    @if ($storage['percent'] >= (int) config('hisabdali.documents.quota_warn_percent'))
        <p class="mt-3 rounded-xl bg-amber-50 text-amber-800 text-sm p-3">{{ __('documents.storage_warning', ['percent' => Display::number($storage['percent'])]) }}</p>
    @endif

    <form method="POST" action="{{ route('panel.documents.renew_store', $document) }}" enctype="multipart/form-data" class="mt-4 grid gap-4 lg:grid-cols-3">
        @csrf
        <section class="card lg:col-span-2 space-y-4">
            <h2 class="font-semibold">{{ __('documents.expiry.new_paper') }}</h2>
            @error('owner')<p class="error">{{ $message }}</p>@enderror
            @error('kind')<p class="error">{{ $message }}</p>@enderror
            <div>
                <label for="files" class="label">{{ __('documents.fields.files') }} <span class="text-red-600" title="{{ __('ui.required_mark') }}">*</span></label>
                <input id="files" type="file" name="files[]" multiple accept="{{ $accept }}" capture="environment" required
                       @class(['input file:mr-3 file:rounded-lg file:border-0 file:bg-emerald-50 file:px-3 file:py-1.5 file:text-emerald-700', 'input-error' => $errors->has('files') || $errors->has('files.*')])>
                <p class="help">{{ __('documents.help.files', ['max' => $maxMb, 'count' => Display::number(config('hisabdali.documents.max_files'))]) }} {{ __('documents.files_are_pages') }}</p>
                @error('files')<p class="error">{{ $message }}</p>@enderror
                @foreach ($errors->get('files.*') as $messages)
                    <p class="error">{{ $messages[0] }}</p>
                @endforeach
            </div>

            <div class="grid gap-4 sm:grid-cols-2">
                <x-form.date name="taken_on" :label="__('documents.fields.taken_on')" />
                @if ($type?->has_expiry)
                    <x-form.date name="expires_on" :label="__('documents.fields.expires_on')" required />
                @else
                    <x-form.date name="expires_on" :label="__('documents.fields.expires_on')" :help="__('documents.help.expires_on')" />
                @endif
                @if ($document->sealed)<p class="help self-center">{{ __('documents.sealed_no_number') }}</p>
                @else<x-form.text name="number" :label="__('documents.fields.number')" :value="$document->number" maxlength="60" />@endif
                <x-form.text name="title" :label="__('documents.fields.title')" :value="$document->title" maxlength="100" :help="__('documents.help.title')" />
                <div class="sm:col-span-2">
                    <x-form.textarea name="notes" :label="__('documents.fields.notes')" maxlength="500" rows="2" />
                </div>
            </div>
            @include('documents::partials.type_hints', ['hints' => DocumentTypes::hints([$kind => '']), 'fixed' => $kind])
        </section>

        <aside class="space-y-3">
            <section class="card text-sm">
                <h2 class="font-semibold">{{ __('documents.expiry.old_paper') }}</h2>
                <dl class="mt-2 space-y-2">
                    <div><dt class="text-gray-500">{{ __('documents.fields.kind') }}</dt><dd class="font-medium">{{ $document::kindLabel($kind) }}</dd></div>
                    <div><dt class="text-gray-500">{{ __('documents.fields.owner') }}</dt><dd class="font-medium">{{ DocumentOwners::label($owner) }}</dd></div>
                    @if ($document->expires_on)<div><dt class="text-gray-500">{{ __('documents.fields.expires_on') }}</dt><dd class="font-medium">{{ Display::date($document->expires_on) }} @include('documents::partials.end_date', ['document' => $document])</dd></div>@endif
                </dl>
            </section>
            <button type="submit" class="btn-primary w-full justify-center">{{ __('documents.save') }}</button>
        </aside>
    </form>
</x-layouts.panel>
