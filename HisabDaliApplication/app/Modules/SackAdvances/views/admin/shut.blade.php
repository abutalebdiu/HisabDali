{{-- M61.04 Shut it again, with a reason. Needs $permit. Added by hand (batch 37). --}}
<details class="mt-3 border-t border-gray-100 pt-3" @error('reason') open @enderror><summary class="cursor-pointer text-sm text-red-700">{{ __('sack_advance_permits.shut.title') }}</summary>
    <form method="POST" action="{{ route('admin.sack_advances.shut', $permit) }}" class="mt-3 space-y-3" novalidate>@csrf
        <p class="text-sm text-gray-700">{{ __('sack_advance_permits.shut.help_'.($permit->business_id === null ? 'platform' : 'business')) }}</p>
        <x-form.text name="reason" :label="__('sack_advance_permits.fields.reason')" maxlength="500" required />
        <button type="submit" class="btn-danger">{{ __('sack_advance_permits.shut.button') }}</button></form></details>
