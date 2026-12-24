{{-- M49.03 What has to be written down before anything opens. Needs $today and $platform_form (true for the opinion of the whole platform). Added by hand (batch 30). --}}
@php $f = fn (string $k) => __('coop_loan_permits.fields.'.$k); $h = fn (string $k) => __('coop_loan_permits.help.'.$k); $p = fn (string $k) => $platform_form ? __('coop_loan_permits.platform.'.$k) : $f($k); @endphp
@error('permit')<p class="error" role="alert">{{ $message }}</p>@enderror
@unless ($platform_form)<x-form.select name="kind" :label="$f('kind')" :options="collect(\App\Modules\CoopLoans\Models\CoopLoanPermit::KINDS)->mapWithKeys(fn ($k) => [$k => __('coop_loan_permits.kinds.'.$k)])->all()" required />@endunless
<x-form.text name="given_by" :label="$p('given_by')" :help="$platform_form ? null : $h('given_by')" maxlength="150" required />
<div class="grid gap-3 sm:grid-cols-2"><x-form.text name="number" :label="$p('number')" maxlength="80" required /><x-form.date name="issued_on" :label="$f('issued_on')" :max="$today" required /></div>
@unless ($platform_form)<div class="grid gap-3 sm:grid-cols-2"><x-form.date name="valid_until" :label="$f('valid_until')" :help="$h('valid_until')" /><x-form.checkbox name="no_end" :label="$f('no_end')" /></div>@endunless
<x-form.text name="checked_by" :label="$f('checked_by')" maxlength="120" required />
<x-form.textarea name="words" :label="$p('words')" :help="$h('words')" maxlength="2000" rows="4" required />
