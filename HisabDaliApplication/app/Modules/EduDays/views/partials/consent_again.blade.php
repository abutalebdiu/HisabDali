{{-- M74.03 On the page of the consents of a student: his guardian said yes to an older text that did not speak of the attendance (or of SMS about it): the yes to the new one. Needs $kind, $c (EduConsent or null), $student, $to, $today. Added by hand (batch 44). --}}
@php use App\Modules\EduDays\Support\Sessions; use App\Modules\EduStudents\Models\EduConsent; use App\Modules\EduStudents\Support\Consents; @endphp
@if ($c?->given && ! Consents::covers($c, Sessions::CONSENT))
    <form method="POST" action="{{ $to('consents.save', $student) }}" class="mt-2 space-y-2 rounded-lg bg-amber-50 p-3 text-sm text-amber-900">@csrf<input type="hidden" name="kind" value="{{ $kind }}"><input type="hidden" name="given" value="1"><input type="hidden" name="day" value="{{ $today }}">
        <p>{{ __('edu_days.consent.'.$kind) }}</p>
        <div class="flex flex-wrap items-end gap-2"><div><label class="label" for="again_{{ $kind }}">{{ __('edu_students.fields.how') }}</label><select name="how" id="again_{{ $kind }}" class="input">@foreach (EduConsent::HOWS as $how)<option value="{{ $how }}">{{ __('edu_students.consent.how.'.$how) }}</option>@endforeach</select></div>
            <button type="submit" class="btn-secondary">{{ __('edu_days.consent.do') }}</button></div></form>
@endif
