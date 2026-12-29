{{-- M73.01, M74.02 The yes of the guardian at the end of a form: how it was given, and SMS as a tick of its own that is never set beforehand. Needs $to; $paper (address of the paper to sign). Added by hand (batch 43). --}}
@php use App\Modules\EduStudents\Models\EduConsent; use App\Support\TickBox; $how = is_string(old('consent_how')) ? old('consent_how') : ''; @endphp
<fieldset class="rounded-lg border border-gray-200 p-3"><legend class="px-1 font-semibold">{{ __('edu_students.consent.legend') }} <span class="text-red-600">*</span></legend>
    <p class="text-sm text-gray-700">{{ __('edu_students.consent.ask') }} <a href="{{ $paper ?? $to('consent') }}" target="_blank" rel="noopener" class="btn-link !px-0">{{ __('edu_students.consent.paper') }}</a></p>
    <div class="mt-2 space-y-1">@foreach (EduConsent::HOWS as $key)<label class="flex items-center gap-2 py-1.5"><input type="radio" name="consent_how" value="{{ $key }}" class="h-5 w-5 border-gray-300 text-emerald-600" @checked($how === $key)> {{ __('edu_students.consent.how.'.$key) }}</label>@endforeach</div>
    @error('consent_how')<p class="error" role="alert">{{ $message }}</p>@enderror
    <label class="mt-2 flex items-start gap-2 border-t border-gray-100 pt-3">{{ TickBox::mark('consent_sms') }}<input type="checkbox" name="consent_sms" value="1" class="mt-0.5 h-5 w-5 rounded border-gray-300 text-emerald-600" @checked(TickBox::on('consent_sms'))> <span>{{ __('edu_students.consent.sms') }}<span class="help block">{{ __('edu_students.consent.sms_help') }}</span></span></label>
</fieldset>
