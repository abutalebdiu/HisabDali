{{-- M75.01 The student and the guardian of a place: the parts are those of EduStudents. Needs $guardian, $brothers, $house, $school, $to, $w, $today. Added by hand (batch 44). --}}
<x-form.text name="name" :label="$w('edu_students.fields.name')" required maxlength="100" autocomplete="off" />
@if ($guardian !== null)
    <div class="rounded-lg bg-gray-50 px-3 py-2"><input type="hidden" name="party_id" value="{{ $guardian->getKey() }}"><p>{{ $w('edu_students.fields.guardian_name') }}: <strong>{{ $guardian->name }}</strong></p><p class="text-sm text-gray-600">{{ $w('edu_students.brothers') }}: {{ $brothers->map(fn ($s) => $s->label())->implode(', ') }}</p></div>
    <x-form.select name="relation" :label="$w('edu_students.fields.relation')" :value="$brothers->first()?->relation === 'self' ? 'guardian' : $brothers->first()?->relation" :options="\Illuminate\Support\Arr::only($w('edu_students.relations'), ['father', 'mother', 'guardian'])" required />
    @error('party_id')<p class="error" role="alert">{{ $message }}</p>@enderror
@else
    @include('edu_students::partials.guardian')
@endif
<x-form.date name="on" :label="$w('edu_students.fields.on')" :value="$today" required />
