{{-- M49.03 The committee does not give it. Added by hand (batch 30). --}}
<form method="POST" action="{{ route('panel.coop_loans.refuse', $loan) }}" class="card mb-4 max-w-2xl space-y-4" novalidate>@csrf
    @include('coop_loans::forms.head', ['title' => __('coop_loans.approve.refuse')])
    <x-form.date name="day" :label="__('coop_loans.fields.day')" :value="$today" :max="$today" required />
    <x-form.textarea name="words" :label="__('coop_loans.fields.why')" maxlength="500" rows="2" required />
    <button type="submit" class="btn-danger">{{ __('coop_loans.approve.refuse_button') }}</button>
</form>
