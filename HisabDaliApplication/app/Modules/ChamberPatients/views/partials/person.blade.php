{{-- M76.01 Name, mobile and consent of a new patient; also in the form of a serial. No other field may be added here. $first: open at once. Added by hand (batch 44). --}}
@php use App\Modules\ChamberPatients\Support\PatientHouses; use App\Modules\ChamberPatients\Models\ChamberConsent; $house ??= PatientHouses::CHAMBER; $p = fn (string $k) => PatientHouses::say($house, $k); @endphp
<x-form.text name="name" :label="$p('fields.name')" maxlength="80" autocomplete="off" />
<x-form.mobile name="mobile" :label="$p('fields.mobile')" :help="$p('help.mobile')" autocomplete="off" />
@error('again')<div class="rounded-lg border border-amber-300 bg-amber-50 p-3 text-sm" role="alert"><p>{{ $message }}</p><label class="mt-2 flex items-center gap-2 py-1 font-medium"><input type="checkbox" name="again" value="1" class="size-5 rounded border-gray-300 text-emerald-600">{{ $p('again') }}</label></div>@enderror
<fieldset class="space-y-2 rounded-lg bg-gray-50 p-3 text-sm"><legend class="sr-only">{{ $p('consent.title') }}</legend>
    <p class="text-gray-700">{{ $p('consent.short') }} <a href="{{ PatientHouses::route($house, 'patients.paper') }}" class="underline" target="_blank" rel="noopener">{{ $p('consent.whole') }}</a></p>
    <label class="flex items-start gap-2 py-1"><input type="checkbox" name="agreed" value="1" @checked(old('agreed')) class="mt-0.5 size-5 rounded border-gray-300 text-emerald-600"><span>{{ $p('consent.yes_data') }}</span></label>
    <label class="flex items-start gap-2 py-1"><input type="checkbox" name="sms" value="1" @checked(old('sms')) class="mt-0.5 size-5 rounded border-gray-300 text-emerald-600"><span>{{ $p('consent.yes_sms') }}</span></label>
    <div class="grid grid-cols-2 gap-3">
        <x-form.select name="how" :label="$p('fields.how')" :options="$p('consent.how')" :value="ChamberConsent::HOWS[0]" />
        <x-form.select name="given_by" :label="$p('fields.given_by')" :options="$p('consent.by')" :value="ChamberConsent::BY[0]" />
    </div>
</fieldset>
