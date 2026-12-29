{{-- M76.01 /admin/chamber_patients: the switch for names of patients in chambers, with the lawyer's opinion behind it. Batch 45: one block for chambers and one for diagnostic centres, each with its own opinion. Needs what PatientGateController::index gives. Added by hand (batch 44). --}}
@php use App\Modules\ChamberPatients\Support\PatientHouses; use App\Support\Display; $typed = is_string($typed = old('house')) ? $typed : PatientHouses::CHAMBER; @endphp
<x-layouts.admin :title="__('chamber_gates.page')">
    <h1 class="text-xl font-semibold sm:text-2xl">{{ __('chamber_gates.page') }}</h1>
    <p class="max-w-3xl text-sm text-gray-600">{{ __('chamber_gates.page_intro') }}</p>
@foreach ($blocks as $house => ['gate' => $gate, 'past' => $past, 'kept' => $kept])
    @php $w = fn (string $k, array $v = []) => PatientHouses::gate($house, $k, $v); $f = fn (string $k) => $w('fields.'.$k); $mine = $typed === $house; @endphp
    <h2 class="mt-6 text-lg font-semibold">{{ $w('title') }}</h2>
    <p class="mb-2 max-w-3xl text-sm text-gray-600">{{ $w('intro') }}</p>
    <p class="mb-4 max-w-3xl rounded-lg bg-amber-50 px-3 py-2 text-sm text-amber-900">{{ $w('sources') }}</p>
    <section class="card max-w-3xl text-sm">
        <h3 class="mb-2 text-base font-semibold">{{ $w('now') }} <span @class(['ml-1 inline-block rounded-full px-2 py-0.5 text-xs font-normal', 'bg-emerald-50 text-emerald-800' => $gate, 'bg-gray-100 text-gray-700' => ! $gate])>{{ $w($gate ? 'state.open' : 'state.shut') }}</span></h3>
        @if ($mine)@error('gate')<p class="error" role="alert">{{ $message }}</p>@enderror @endif
        @if ($gate)@include('chamber_patients::admin._gate', ['row' => $gate])@else<p class="text-gray-700">{{ $w('none') }}</p>@endif
        <p class="mt-2 text-gray-700">{{ $w('kept', ['n' => Display::number($kept)]) }}</p>
        {{-- What was typed into the form of the other house does not come up here. --}}
        @if ($may && ($mine || $errors->isEmpty()))
            <details class="mt-3 border-t border-gray-100 pt-3" @if ($errors->hasAny(['lawyer', 'opinion_on', 'words', 'keep_months', 'gate'])) open @endif><summary class="cursor-pointer font-medium text-indigo-700">{{ $w($gate ? 'form_new' : 'form') }}</summary>
                <form method="POST" action="{{ route('admin.chamber_patients.open') }}" class="mt-3 space-y-3" novalidate>@csrf<input type="hidden" name="house" value="{{ $house }}">
                    <x-form.text name="lawyer" :id="$house.'_lawyer'" :label="$f('lawyer')" maxlength="150" required />
                    <x-form.date name="opinion_on" :id="$house.'_opinion_on'" :label="$f('opinion_on')" :max="$today" required />
                    <x-form.textarea name="words" :id="$house.'_words'" :label="$f('words')" :help="$w('help.words')" maxlength="2000" rows="4" required />
                    <x-form.text name="keep_months" :id="$house.'_keep_months'" :label="$f('keep_months')" :help="$w('help.keep_months')" inputmode="numeric" maxlength="6" required />
                    <button type="submit" class="btn-primary !bg-indigo-600 hover:!bg-indigo-700">{{ $w('button') }}</button></form></details>
            @if ($gate)
                <details class="mt-3 border-t border-gray-100 pt-3" @error('reason') open @enderror><summary class="cursor-pointer text-red-700">{{ $w('shut.title') }}</summary>
                    <form method="POST" action="{{ route('admin.chamber_patients.shut', $gate) }}" class="mt-3 space-y-3" novalidate>@csrf<input type="hidden" name="house" value="{{ $house }}">
                        <p class="text-gray-700">{{ $w('shut.help') }}</p><x-form.text name="reason" :id="$house.'_reason'" :label="$f('reason')" maxlength="500" required />
                        <button type="submit" class="btn-danger">{{ $w('shut.button') }}</button></form></details>
            @endif
        @endif
        @if ($past->isNotEmpty())<details class="mt-3 border-t border-gray-100 pt-3"><summary class="cursor-pointer">{{ $w('history') }}</summary><ul class="mt-2 divide-y divide-gray-100">@foreach ($past as $row)<li class="py-2">@include('chamber_patients::admin._gate')</li>@endforeach</ul></details>@endif
    </section>
@endforeach
</x-layouts.admin>
