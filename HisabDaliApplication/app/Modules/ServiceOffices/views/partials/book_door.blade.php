{{-- M81.16 On the booking form for an office: who is there, the office's own number, and whether it waits for an approval. Needs $user and $office (OfficePlace). Added by hand (batch 48). --}}
@php
    use App\Modules\Ledger\Support\Money; use App\Modules\ServiceOffices\Support\OfficeRules;
    $contact = $office->contact !== null && ! $office->contact->is($user) ? $office->contact : null; $above = $office->office->approval_above_paisa;
@endphp
<input type="hidden" name="for" value="{{ $office->getKey() }}">
@error('for')<p class="error sm:col-span-2">{{ $message }}</p>@enderror
@if ($contact !== null)
    <fieldset class="sm:col-span-2">
        <legend class="label">{{ __('service_offices.book.at_door') }}</legend>
        <div class="grid gap-2 sm:grid-cols-2">
            @foreach (['place' => $contact->name, 'me' => __('service_offices.book.door_me', ['name' => $user->name])] as $key => $name)
                <label class="flex cursor-pointer items-center gap-2 rounded-lg border border-gray-300 px-3 py-2.5 text-sm has-checked:border-teal-600 has-checked:bg-teal-50"><input type="radio" name="at_door" value="{{ $key }}" @checked(old('at_door', 'place') === $key) class="h-4 w-4 accent-teal-600"> <span class="font-medium text-gray-900">{{ $name }}</span></label>
            @endforeach
        </div>
    </fieldset>
@endif
<x-form.text name="reference" :label="__('service_offices.book.reference')" maxlength="60" :help="__('service_offices.book.reference_help')" />
@if (! OfficeRules::person((string) $user->getKey(), (string) $office->service_office_id)?->may('approve'))
    <p class="rounded-xl bg-amber-50 px-4 py-3 text-sm text-amber-900 sm:col-span-2">{{ $above === null ? __('service_offices.book.waits_always') : __('service_offices.book.waits_above', ['amount' => Money::show($above)]) }}</p>
@endif
