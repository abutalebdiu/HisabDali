{{-- M50.01 The last day of an owner or tenant; what the flat owes stands above. Needs $person, $flat, $today, $state, $take. Added by hand (batch 31). --}}
@php use App\Modules\CoopSavings\Support\SheetList; use App\Modules\Flats\Models\Flat; $title = __('flats.out.title', ['flat' => $flat->label(), 'name' => $person->party?->name]); @endphp
<x-layouts.panel :title="$title">
    <p class="mb-2 text-sm"><a href="{{ route('panel.flats.show', $flat) }}" class="btn-link !px-0">← {{ $flat->label() }}</a></p>
    <h1 class="mb-1 text-xl font-semibold sm:text-2xl">{{ $title }}</h1><p class="mb-3 max-w-2xl text-sm text-gray-600">{{ __('flats.out.help.'.$person->kind) }}</p>
    @error('form')<p class="alert-error mb-3 max-w-2xl" role="alert">{{ $message }}</p>@enderror
    @if ($state !== null)<div @class(['mb-3 max-w-2xl rounded-lg px-3 py-3 text-sm', 'bg-amber-50 text-amber-900' => $state['owed'] > 0, 'bg-gray-50' => $state['owed'] === 0])><p class="font-medium">{{ $state['owed'] > 0 ? __('flats.out.owes', ['sum' => SheetList::sum($state['owed'])]) : ($state['ahead'] > 0 ? __('flats.out.ahead', ['sum' => SheetList::sum($state['ahead'])]) : __('flats.out.clear')) }}</p>
        @if ($state['owed'] > 0 || $state['ahead'] > 0)<p class="mt-1">{{ __('flats.out.stays') }}</p>@endif @if ($take && $state['owed'] > 0)<a href="{{ route('panel.flat_charges.take', $flat) }}" class="btn-secondary mt-2">{{ __('flats.out.take') }}</a>@endif</div>@endif
    <form method="POST" action="{{ route('panel.flats.out.store', $person) }}" class="card max-w-2xl space-y-4" novalidate>@csrf
        <x-form.date name="day" :label="__('flats.fields.day')" :value="$today" required />
        @if ($person->kind === 'tenant')<fieldset><legend class="label">{{ __('flats.out.then') }}</legend>@foreach ([Flat::EMPTY, Flat::OWNER_LIVES] as $s)<label class="mt-1 flex items-center gap-2 text-sm"><input type="radio" name="state" value="{{ $s }}" class="h-5 w-5 border-gray-300 text-emerald-600" @checked(old('state', Flat::EMPTY) === $s)> {{ __('flats.options.state.'.$s) }}</label>@endforeach</fieldset>@endif
        <x-form.text name="words" :label="__('flats.fields.words')" maxlength="200" />
        <div class="flex flex-wrap gap-2"><button type="submit" class="btn-primary">{{ __('flats.out.button.'.$person->kind) }}</button><a href="{{ route('panel.flats.show', $flat) }}" class="btn-secondary">{{ __('ui.cancel') }}</a></div>
    </form>
</x-layouts.panel>
