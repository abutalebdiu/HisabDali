{{-- M79.08 Fields of a bonus. Needs $bonus, $people, $today. Added by hand (batch 19). --}}
@php
    use App\Support\Display;
    $f = fn (string $k) => __('payroll.bonus.fields.'.$k); $h = fn (string $k) => __('payroll.bonus.help.'.$k);
    $chosen = \App\Support\TickBox::picked('employees', (array) $bonus->employee_ids);
    $amount = $bonus->value ? rtrim(rtrim(\App\Modules\Ledger\Support\Money::toTaka($bonus->value), '0'), '.') : null;
@endphp
<section class="card grid gap-4 sm:grid-cols-2">
    <x-form.select name="kind" :label="$f('kind')" :options="__('payroll.bonus.kinds')" :value="$bonus->kind" required />
    <x-form.text name="name" :label="$f('name')" :value="$bonus->name" :help="$h('name')" maxlength="80" required />
    <x-form.date name="day" :label="$f('day')" :value="$bonus->day?->toDateString() ?? $today" :help="$h('day')" required />
    <x-form.select name="pay_with" :label="$f('pay_with')" :options="__('payroll.bonus.pay_withs')" :value="$bonus->pay_with" required />
    <x-form.text type="month" name="month" :label="$f('month')" :value="$bonus->month" :help="$h('month')" />
</section>
<section class="card grid gap-4 sm:grid-cols-2">
    <x-form.number name="amount" :label="$f('amount')" :value="$amount" required />
    <x-form.select name="way" :label="$f('way')" :options="__('payroll.bonus.ways')" :value="$bonus->way" required />
    <x-form.number name="min_months" :label="$f('min_months')" :value="$bonus->min_months" :help="$h('months')" :decimals="0" required />
    <x-form.select name="shorter" :label="$f('shorter')" :options="__('payroll.bonus.shorters')" :value="$bonus->shorter" required />
</section>
<section class="card">
    <p class="help mb-3 !mt-0">{{ $h('attendance') }}</p>
    <div class="grid gap-4 sm:grid-cols-2"><x-form.number name="max_absent" :label="$f('max_absent')" :value="$bonus->max_absent" :decimals="0" /><x-form.number name="max_late" :label="$f('max_late')" :value="$bonus->max_late" :decimals="0" /></div>
</section>
<section class="card">
    <h2 class="mb-2 font-semibold">{{ $f('who') }}</h2>
    @php $who = old('who', $bonus->for_all ? 'all' : 'chosen'); @endphp
    <div class="mb-3 flex flex-wrap gap-4 text-sm">
        <label class="flex items-center gap-2"><input type="radio" name="who" value="all" @checked($who !== 'chosen')> {{ __('payroll.bonus.for_all') }}</label>
        <label class="flex items-center gap-2"><input type="radio" name="who" value="chosen" @checked($who === 'chosen')> {{ $f('employees') }}:</label>
    </div>
    @error('employees')<p class="error">{{ $message }}</p>@enderror
    {{ \App\Support\TickBox::mark('employees') }}
    <div class="grid gap-2 text-sm sm:grid-cols-2 lg:grid-cols-3">@foreach ($people as $e)<label class="flex items-center gap-2"><input type="checkbox" name="employees[]" value="{{ $e->id }}" class="h-5 w-5 rounded border-gray-300 text-emerald-600" @checked(in_array((string) $e->id, $chosen, true))> {{ $e->displayName() }} <span class="text-xs text-gray-500">{{ Display::digits($e->number) }}</span></label>@endforeach</div>
</section>
