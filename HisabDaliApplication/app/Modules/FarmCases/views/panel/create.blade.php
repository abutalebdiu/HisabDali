{{-- M27.04 Ask an expert (/panel/farm_cases/create). Needs $whyNot (CaseException or null), $plants, $chosen, $look (or null), $start, $formKey. Added by hand (batch 25). --}}
@php use App\Modules\FarmCases\Support\CaseSettings; use App\Support\Display; $most = (int) CaseSettings::get('photos') - ($look?->files->count() ?? 0); @endphp
<x-layouts.panel :title="__('farm_cases.new')">
    <a href="{{ route('panel.farm_cases.index') }}" class="btn-link !px-0">← {{ __('farm_cases.title') }}</a>
    <h1 class="mb-1 text-xl font-semibold sm:text-2xl">{{ __('farm_cases.new') }}</h1>
    @if ($whyNot)
        <div class="card max-w-2xl space-y-3"><p role="status">{{ $whyNot->userMessage() }}</p>
            @allowed('agri.advice.knowledge.view')<a href="{{ route('panel.farm_knowledge.index') }}" class="btn-secondary">{{ __('crop_photos.read_list') }}</a>@endallowed</div>
    @else
        <p class="mb-4 max-w-2xl text-sm text-gray-600">{{ __('farm_cases.new_help', ['hours' => Display::number((int) CaseSettings::get('answer_hours'))]) }}</p>
        <form method="POST" action="{{ route('panel.farm_cases.store') }}" enctype="multipart/form-data" class="card max-w-2xl space-y-5" novalidate>
            @csrf
            <input type="hidden" name="form_key" value="{{ old('form_key', $formKey) }}">
            @if ($look)
                <input type="hidden" name="crop_photo_id" value="{{ $look->getKey() }}">
                <div><p class="label">{{ __('farm_cases.from_look') }}</p><div class="flex flex-wrap gap-2">@foreach ($look->files as $file)<img src="{{ route('panel.crop_photos.picture', [$look, $file->page]) }}" alt="{{ __('farm_cases.picture') }}" class="h-24 rounded-lg border border-gray-200">@endforeach</div></div>
            @endif
            @error('crop_photo_id')<p class="error">{{ $message }}</p>@enderror
            @include('crop_photos::partials.plant')
            <x-form.textarea name="question" :label="__('farm_cases.fields.question')" :help="__('farm_cases.question_help')" :value="$start['question'] ?? null" :maxlength="((array) CaseSettings::get('question'))[1]" required />
            <x-form.select name="plant_part" :label="__('crop_photos.fields.plant_part')" :options="__('crop_photos.parts')" :value="$start['plant_part'] ?? null" />
            <x-form.number name="began_days" :label="__('crop_photos.fields.began_days')" :help="__('crop_photos.began_help')" :value="$start['began_days'] ?? null" :decimals="0" />
            <x-form.textarea name="tried" :label="__('farm_cases.fields.tried')" :help="__('farm_cases.tried_help')" :maxlength="(int) CaseSettings::get('tried_max')" />
            @if ($most > 0)@include('crop_photos::partials.pictures', ['most' => $most, 'required' => false, 'label' => __($look ? 'farm_cases.more_pictures' : 'crop_photos.fields.photos')])@endif
            <p class="rounded-xl bg-gray-50 p-3 text-sm text-gray-700">{{ __('farm_cases.what_is_seen') }}</p>
            <button type="submit" class="btn-primary">{{ __('farm_cases.send') }}</button>
        </form>
    @endif
</x-layouts.panel>
