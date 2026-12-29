{{-- M73.01, M74.02 Who the guardian is: relation, name, mobile, and the question that a refusal asks. Needs $school; $relation (what is written now). Added by hand (batch 43). --}}
@php use App\Modules\EduStudents\Models\EduStudent; use App\Support\TickBox; $ask = session('ask'); @endphp
<x-form.select name="relation" :label="$w('edu_students.fields.relation')" :value="$relation ?? null" :options="array_intersect_key($w('edu_students.relations'), array_flip($school ? array_diff(EduStudent::RELATIONS, ['self']) : EduStudent::RELATIONS))" required />
@unless ($school)<label class="flex items-start gap-2">{{ TickBox::mark('adult') }}<input type="checkbox" name="adult" value="1" class="mt-0.5 h-5 w-5 rounded border-gray-300 text-emerald-600" @checked(TickBox::on('adult'))> <span>{{ $w('edu_students.fields.adult') }}<span class="help block">{{ $w('edu_students.help.adult') }}</span></span></label>@error('adult')<p class="error" role="alert">{{ $message }}</p>@enderror @endunless
<x-form.text name="guardian_name" :label="$w('edu_students.fields.guardian_name')" maxlength="100" autocomplete="off" :help="$school ? null : $w('edu_students.help.guardian_self')" />
<x-form.mobile name="guardian_mobile" :label="$w('edu_students.fields.guardian_mobile')" :help="$w('edu_students.help.guardian_mobile')" />
@error('same')<p class="error" role="alert">{{ $message }}</p>@enderror
@if ($ask === 'same' || $ask === 'again')<label class="flex items-center gap-2 rounded-lg bg-amber-50 px-3 py-3 text-amber-900"><input type="checkbox" name="same" value="1" class="h-5 w-5"> {{ $w('edu_students.ask.same') }}</label>@endif
@error('again')<p class="error" role="alert">{{ $message }}</p>@enderror
@if ($ask === 'again')<label class="flex items-center gap-2 rounded-lg bg-amber-50 px-3 py-3 text-amber-900"><input type="checkbox" name="again" value="1" class="h-5 w-5"> {{ $w('edu_students.ask.again') }}</label>@endif
