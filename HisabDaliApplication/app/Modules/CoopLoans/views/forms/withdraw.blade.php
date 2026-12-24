{{-- M49.03 The request is taken back. Added by hand (batch 30). --}}
<form method="POST" action="{{ route('panel.coop_loans.withdraw', $loan) }}" class="card mb-4 max-w-2xl space-y-4" novalidate>@csrf
    @include('coop_loans::forms.head', ['title' => __('coop_loans.withdraw.title')])
    <p class="text-sm text-gray-700">{{ __('coop_loans.withdraw.help') }}</p>
    <x-form.textarea name="words" :label="__('coop_loans.fields.why')" maxlength="500" rows="2" required />
    <button type="submit" class="btn-danger">{{ __('coop_loans.withdraw.button') }}</button>
</form>
