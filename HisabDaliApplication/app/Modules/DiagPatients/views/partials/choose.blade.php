{{-- M77.02 The patient of a bill, inside its form: search by mobile, name or number and quick add with consent, each a button that posts the whole form and brings it back filled in; field "patient". While the gate is shut only one calm line; who may not see names sees nothing. Works without javascript. Added by hand (batch 45). --}}
@php
    use App\Modules\ChamberPatients\Support\PatientHouses; use App\Modules\CommunityPeople\Support\PeopleList; use App\Modules\DiagPatients\Support\BillPatients; use App\Support\Access\CurrentBusiness;
    $house = PatientHouses::DIAGNOSTIC; $dw = fn (string $k, array $v = []) => __('diag_patients.choose.'.$k, $v);
    $was = old('patient', request()->query('patient')); $dp = BillPatients::form(CurrentBusiness::get(), is_string($was) ? $was : null);
    $radio = 'size-5 border-gray-300 text-emerald-600'; $line = fn ($p) => implode(' · ', array_filter([$p->plain(), PeopleList::mobile($p->mobile())]));
@endphp
@if ($dp['names'])
    <fieldset class="space-y-3 rounded-lg border border-gray-200 p-3"><legend class="px-1 text-sm font-medium text-gray-700">{{ $dw('title') }}</legend>
        @error('patient')<p class="error" role="alert">{{ $message }}</p>@enderror
        @if ($dp['chosen'] !== null)
            <label class="flex items-start gap-2 rounded-lg bg-emerald-50 px-3 py-2 text-sm"><input type="radio" name="patient" value="{{ $dp['chosen']->getKey() }}" checked class="mt-0.5 {{ $radio }}"><span><span class="font-medium">{{ $dp['chosen']->name() }}</span><span class="block text-gray-600">{{ $line($dp['chosen']) }}</span></span></label>
        @endif
        @foreach ($dp['found'] ?? [] as $p)@continue($dp['chosen']?->is($p))
            <label class="flex items-start gap-2 px-3 py-1 text-sm"><input type="radio" name="patient" value="{{ $p->getKey() }}" class="mt-0.5 {{ $radio }}"><span><span class="font-medium">{{ $p->name() }}</span><span class="block text-gray-600">{{ $line($p) }}</span></span></label>
        @endforeach
        @if ($dp['chosen'] !== null || ($dp['found'] ?? collect())->isNotEmpty())<label class="flex items-center gap-2 px-3 py-1 text-sm"><input type="radio" name="patient" value="" @checked($dp['chosen'] === null) class="{{ $radio }}">{{ $dw('nobody') }}</label>@endif
        @if ($dp['found'] !== null && $dp['found']->isEmpty())<p class="text-sm text-gray-600">{{ $dw('none') }}</p>@endif
        <div class="flex gap-2"><input type="search" name="patient_q" maxlength="100" class="input" placeholder="{{ $dw('search') }}" aria-label="{{ $dw('search') }}" autocomplete="off"><button type="submit" formaction="{{ route('panel.diag_patients.pick') }}" formnovalidate class="btn-secondary shrink-0">{{ __('ui.search') }}</button></div>
        @if ($dp['writes'])
            <details @if ($errors->hasAny(['name', 'mobile', 'how', 'given_by', 'again'])) open @endif><summary class="cursor-pointer py-1 text-sm font-medium text-emerald-800">{{ $dw('new') }}</summary>
                <div class="mt-2 space-y-3">@include('chamber_patients::partials.person')<button type="submit" formaction="{{ route('panel.diag_patients.quick') }}" formnovalidate class="btn-secondary w-full sm:w-auto">{{ $dw('add') }}</button></div></details>
        @endif
    </fieldset>
@elseif (! $dp['open'])<p class="text-sm text-gray-600">{{ $dw('shut') }}</p>@endif
