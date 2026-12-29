{{-- M76.01 One small form for a serial. Needs $place (of several chambers, or null), $day, $sittings, $names, $writes, $open (gate), $patient (chosen, or null), $family, $key, $came (here | phone), $choose (may the day be changed). Added by hand (batch 44). --}}
@php
    use App\Modules\ChamberSerials\Models\ChamberSerial; use App\Modules\ChamberSerials\Support\Hours; use App\Modules\CommunityPeople\Support\PeopleList;
    $w = fn (string $k, array $v = []) => __('chamber_serials.'.$k, $v); $on = $sittings->filter(fn ($s) => $s->schedule !== null && ! $s->off)->values(); $kind = old('kind', $patient !== null ? 'old' : 'new'); $was = old('came', $came);
@endphp
<form method="POST" action="{{ route('panel.chamber_serials.store') }}" class="space-y-4" novalidate>@csrf<input type="hidden" name="form_key" value="{{ $key }}">@if ($place ?? null)<input type="hidden" name="place" value="{{ $place->getKey() }}">@endif
    @foreach (['form', 'place', 'day', 'sitting', 'patient', 'follows'] as $f)@error($f)<p class="error" role="alert">{{ $message }}</p>@enderror @endforeach
    @if ($choose)<x-form.date name="day" :label="$w('fields.day')" :value="$day" required />@else<input type="hidden" name="day" value="{{ $day }}">@endif
    <fieldset><legend class="label">{{ $w('fields.kind') }}</legend><div class="grid grid-cols-3 gap-2">@foreach (ChamberSerial::KINDS as $k)<label class="flex cursor-pointer items-center justify-center gap-1.5 rounded-lg border border-gray-300 px-2 py-3 text-center text-sm has-[:checked]:border-emerald-600 has-[:checked]:bg-emerald-50 has-[:checked]:font-medium"><input type="radio" name="kind" value="{{ $k }}" @checked($kind === $k) class="size-4 border-gray-300 text-emerald-600">{{ $w('kinds.'.$k) }}</label>@endforeach</div>@error('kind')<p class="error">{{ $message }}</p>@enderror</fieldset>
    <fieldset><legend class="sr-only">{{ $w('fields.came') }}</legend><div class="grid grid-cols-2 gap-2">@foreach (['here', 'phone'] as $k)<label class="flex cursor-pointer items-center justify-center gap-1.5 rounded-lg border border-gray-300 px-2 py-3 text-sm has-[:checked]:border-emerald-600 has-[:checked]:bg-emerald-50"><input type="radio" name="came" value="{{ $k }}" @checked($was === $k) class="size-4 border-gray-300 text-emerald-600">{{ $w('came.'.$k) }}</label>@endforeach</div></fieldset>
    @if ($on->count() > 1)<div><label class="label" for="give_sitting">{{ $w('fields.sitting') }}</label><select id="give_sitting" name="sitting" class="input"><option value="">{{ $w('sitting_now') }}</option>@foreach ($on as $s)<option value="{{ $s->schedule->getKey() }}" @selected(old('sitting') === (string) $s->schedule->getKey())>{{ Hours::span($s->from, $s->until) }} ({{ $w('taken_n', ['n' => \App\Support\Display::number($s->taken)]) }})</option>@endforeach</select></div>@endif
    @if ($patient !== null)
        <p class="rounded-lg bg-emerald-50 px-3 py-2 text-sm"><input type="hidden" name="patient" value="{{ $patient->getKey() }}"><span class="font-medium">{{ $patient->name() }}</span> · {{ $patient->plain() }} · <a href="{{ url()->current() }}" class="underline">{{ $w('other_person') }}</a></p>
    @elseif ($writes)
        @if ($family->isNotEmpty())<fieldset class="space-y-1 rounded-lg border border-amber-300 bg-amber-50 p-3 text-sm" role="alert"><legend class="sr-only">{{ __('chamber_patients.fields.patient') }}</legend><p>{{ $errors->first('family') }}</p>
            @foreach ($family as $p)<label class="flex items-center gap-2 py-1"><input type="radio" name="patient" value="{{ $p->getKey() }}" class="size-5 border-gray-300 text-emerald-600"><span class="font-medium">{{ $p->name() }}</span> · {{ $p->plain() }}</label>@endforeach
            <label class="flex items-center gap-2 py-1"><input type="checkbox" name="again" value="1" class="size-5 rounded border-gray-300 text-emerald-600">{{ $w('somebody_new') }}</label></fieldset>
        @elseif ($errors->has('family'))<p class="error" role="alert">{{ $errors->first('family') }}</p>@endif
        <details @if ($errors->hasAny(['name', 'mobile', 'how', 'given_by', 'again', 'family']) || filled(old('name')) || filled(old('mobile'))) open @endif><summary class="cursor-pointer font-medium text-emerald-800">{{ $w('with_name') }}</summary><div class="mt-3 space-y-3">@include('chamber_patients::partials.person')</div></details>
    @elseif (! $open)@include('chamber_patients::partials.shut')@endif
    @include('chamber_serials::partials.sure')
    <button type="submit" class="btn-primary w-full !py-3 text-lg">{{ $w('give') }}</button>
</form>
