{{-- M49.03 The yes of the committee. The total the person sees is sent along, so that a change on another phone is noticed. Added by hand (batch 30). --}}
<form method="POST" action="{{ route('panel.coop_loans.approve', $loan) }}" class="card mb-4 max-w-2xl space-y-4" novalidate>@csrf <input type="hidden" name="total" value="{{ $terms['total'] }}">
    @include('coop_loans::forms.head', ['title' => __('coop_loans.approve.title')])
    <p class="rounded-lg bg-gray-50 px-3 py-2 text-lg font-semibold">{{ __('coop_loans.approve.total', ['sum' => \App\Modules\Ledger\Support\Money::show($terms['total'])]) }}</p>
    @include('coop_loans::partials.terms')
    <x-form.date name="day" :label="__('coop_loans.fields.day')" :value="$today" :max="$today" required />
    <x-form.textarea name="words" :label="__('coop_loans.fields.words')" :help="__('coop_loans.help.words')" maxlength="500" rows="2" required />
    <button type="submit" class="btn-primary">{{ __('coop_loans.approve.button') }}</button>
</form>
