{{-- M78.03 A draft of the list with its source: nothing is saved before he presses. Needs $draft (App\Modules\VetVaccines\Support\Kinds::draft). Written by hand (batch 45). --}}
<x-layouts.panel :title="__('vet_vaccine_kinds.draft.title')">
    <a href="{{ route('panel.vet_vaccine_kinds.index') }}" class="btn-link !px-0">← {{ __('vet_vaccine_kinds.title') }}</a>
    <h1 class="mb-1 mt-1 text-xl font-semibold sm:text-2xl">{{ __('vet_vaccine_kinds.draft.title') }}: {{ __('vet_animals.options.species.'.$draft['species']) }}</h1>
    <p class="mb-3 max-w-2xl text-sm text-gray-600">{{ $draft['source'] }} {{ __('vet_vaccine_kinds.draft.check') }}</p>
    <form method="POST" action="{{ route('panel.vet_vaccine_kinds.draft.save', $draft['key']) }}" class="max-w-2xl">@csrf
        @error('lines')<p class="error">{{ $message }}</p>@enderror
        <ul class="card divide-y divide-gray-100 !py-1 text-sm">@foreach ($draft['lines'] as $i => $line)<li class="py-3"><label class="flex items-start gap-3"><input type="checkbox" name="lines[]" value="{{ $i }}" class="mt-0.5 h-5 w-5 accent-emerald-600" @disabled($line['there'])> <span><span class="block font-medium">{{ $line['name'] }}: {{ __('vet_vaccine_kinds.again.'.$line['again_unit'], ['n' => \App\Support\Display::number($line['again_n'])]) }}</span>@if ($line['note'])<span class="block text-gray-600">{{ $line['note'] }}</span>@endif @if ($line['there'])<span class="block text-gray-600">{{ __('vet_vaccine_kinds.draft.there') }}</span>@endif</span></label></li>@endforeach</ul>
        <button type="submit" class="btn-primary mt-4">{{ __('vet_vaccine_kinds.draft.take') }}</button>
    </form>
</x-layouts.panel>
