{{-- M49.03 Shut it again, with a reason. Needs $permit. Added by hand (batch 30). --}}
<details class="mt-3 border-t border-gray-100 pt-3" @error('reason') open @enderror><summary class="cursor-pointer text-sm text-red-700">{{ __('coop_loan_permits.shut.title') }}</summary>
    <form method="POST" action="{{ route('admin.coop_loans.shut', $permit) }}" class="mt-3 space-y-3" novalidate>@csrf
        <p class="text-sm text-gray-700">{{ __('coop_loan_permits.shut.help_'.($permit->business_id === null ? 'platform' : 'business')) }}</p>
        <x-form.text name="reason" :label="__('coop_loan_permits.fields.reason')" maxlength="500" required />
        <button type="submit" class="btn-danger">{{ __('coop_loan_permits.shut.button') }}</button></form></details>
