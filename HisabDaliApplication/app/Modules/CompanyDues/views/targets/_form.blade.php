{{-- M60.03 A target: the time, how much, and what they give for it. Needs $target, $spans. Added by hand (batch 36). --}}
@php
    use App\Modules\Ledger\Support\Money; use App\Modules\Stock\Support\Num; use App\Support\Display;
    $day = fn (string $d) => Display::date(\Carbon\CarbonImmutable::parse($d));
    $choices = array_map(fn (array $s) => '', $spans);
    foreach ($spans as $key => $s) { $choices[$key] = __('company_dues.target.spans.'.$key).' ('.__('company_dues.target.from_to', ['from' => $day($s[0]), 'to' => $day($s[1])]).')'; }
    $measures = \App\Modules\CompanyDues\Models\CompanyTarget::measures();
    $choices['own'] = __('company_dues.target.spans.own');
    $typed = $target->exists ? ($target->measure === 'money' ? Money::toTaka($target->target_amount) : Display::quantity(Num::format($target->target_amount, Num::QTY))) : null;
@endphp
@include('dairy_cows::partials.radios', ['name' => 'span', 'label' => __('company_dues.target.fields.span'), 'options' => $choices, 'value' => $target->exists ? 'own' : 'month', 'required' => true])
<div class="grid gap-4 sm:grid-cols-2">
    <x-form.date name="from_on" :label="__('company_dues.target.fields.from_on')" :value="$target->from_on?->format('Y-m-d')" :help="__('company_dues.target.help.own')" />
    <x-form.date name="to_on" :label="__('company_dues.target.fields.to_on')" :value="$target->to_on?->format('Y-m-d')" />
</div>
@include('dairy_cows::partials.radios', ['name' => 'measure', 'label' => __('company_dues.target.fields.measure'), 'options' => \Illuminate\Support\Arr::only((array) __('company_dues.target.measures'), $measures), 'value' => $target->measure ?? end($measures), 'required' => true])
<div class="grid gap-4 sm:grid-cols-2">
    <x-form.number name="target" :label="__('company_dues.target.fields.target')" :value="$typed" :decimals="3" required />
    <x-form.text name="reward" :label="__('company_dues.target.fields.reward')" :value="$target->reward" maxlength="200" :help="__('company_dues.target.help.reward')" />
    <x-form.number name="reward_percent" :label="__('company_dues.target.fields.reward_percent')" :value="$target->reward_percent" :decimals="2" :help="__('company_dues.target.help.reward_percent')" />
    @if (count($measures) > 1)<x-form.number name="reward_rate" :label="__('company_dues.target.fields.reward_rate')" :value="$target->reward_rate_paisa ? Money::toTaka($target->reward_rate_paisa) : null" :decimals="2" />@endif
</div>
