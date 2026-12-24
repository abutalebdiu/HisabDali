{{-- M49.03 One entry is taken back. Needs $undo (LoanEntries::undoable). Added by hand (batch 30). --}}
<form method="POST" action="{{ route('panel.coop_loans.undo', $loan) }}" class="card mb-4 max-w-2xl space-y-4" novalidate>@csrf
    @include('coop_loans::forms.head', ['title' => __('coop_loans.undo.title')])
    <p class="text-sm text-gray-700">{{ __('coop_loans.undo.help') }}</p>
    <x-form.select name="what" :label="__('coop_loans.undo.which')" :options="$undo" required />
    <x-form.text name="reason" :label="__('coop_loans.fields.reason')" maxlength="250" required />
    <button type="submit" class="btn-danger">{{ __('coop_loans.undo.button') }}</button>
</form>
