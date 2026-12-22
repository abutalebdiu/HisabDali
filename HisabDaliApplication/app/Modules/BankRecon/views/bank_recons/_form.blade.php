{{-- M13.16 Days and balances of a statement. Needs $recon (or null), $next, and $options when it is new. --}}
@php
    use App\Modules\Ledger\Support\Money;
    use App\Support\Display;
    $paisa = fn (?int $p) => $p === null ? null : Display::digits(Money::toTaka($p));
@endphp
<div class="grid gap-4 sm:grid-cols-2">
    @if ($recon === null)
        <div class="sm:col-span-2">
            <x-form.select name="account_id" :label="__('bank_recons.fields.account_id')" :value="$account" :options="$options" onchange="location = '?account=' + this.value" :help="__('bank_recons.help.account_id')" required />
        </div>
    @endif
    <x-form.date name="starts_on" :label="__('bank_recons.fields.starts_on')" :value="$recon?->starts_on->toDateString() ?? $next['starts_on']" required />
    <x-form.date name="ends_on" :label="__('bank_recons.fields.ends_on')" :value="$recon?->ends_on->toDateString()" required />
    <x-form.text name="opening" inputmode="decimal" :label="__('bank_recons.fields.opening')" :value="$paisa($recon?->opening_paisa ?? $next['opening_paisa'])" :help="__('bank_recons.help.opening')" required />
    <x-form.text name="closing" inputmode="decimal" :label="__('bank_recons.fields.closing')" :value="$paisa($recon?->closing_paisa)" :help="__('bank_recons.help.closing')" required />
    <div class="sm:col-span-2">
        <x-form.text name="note" :label="__('bank_recons.fields.note')" :value="$recon?->note" maxlength="500" />
    </div>
</div>
