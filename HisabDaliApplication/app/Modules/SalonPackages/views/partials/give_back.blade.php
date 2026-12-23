{{-- M42.03 Money back for a package or a card. Needs $action, $back (taka proposed), $offDue (taka proposed), $due (paisa), $accounts, $cash, $button. Added by hand (batch 26). --}}
<form method="POST" action="{{ $action }}" class="mt-3 grid gap-3 sm:grid-cols-2" novalidate>
    @csrf
    <x-form.number name="back" :label="__('salon_packages.back.money')" :value="$back" />
    <x-form.select name="account_id" :label="__('salon_packages.back.account')" :options="$accounts" :value="$cash" />
    @if ($due > 0)<x-form.number name="off_due" :label="__('salon_packages.back.off_due')" :value="$offDue" :help="__('salon_packages.back.due', ['sum' => \App\Modules\Ledger\Support\Money::show($due)])" />@endif
    <x-form.text name="reason" :label="__('salon_packages.reason')" maxlength="200" required />
    <div class="sm:col-span-2"><button type="submit" class="btn-secondary">{{ $button }}</button></div>
</form>
