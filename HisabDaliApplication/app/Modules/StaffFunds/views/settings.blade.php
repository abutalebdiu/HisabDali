{{-- M79.10 The rules of one part (/panel/staff_funds/settings?part=). Needs $part, $set, $allowances, $taxYear. Added by hand (batch 26). --}}
@php
    use App\Modules\Ledger\Support\Money; use App\Modules\StaffFunds\Requests\FundSettingsRequest; use App\Modules\StaffFunds\Support\FundSettings; use App\Support\Display; use Illuminate\Support\Carbon;
    $f = fn (string $k) => __('staff_funds.fields.'.$k);
    $h = fn (string $k) => __('staff_funds.help.'.$k);
    $law = FundSettings::get('gratuity_law');
    [$least, $most] = FundSettings::get('pf_law_bp');
    $odd = $set['pf_own_bp'] < $least || $set['pf_own_bp'] > $most || $set['pf_business_bp'] < $least || $set['pf_business_bp'] > $most;
    $low = $set['gratuity_days'] < $law['days'] || $set['gratuity_long_days'] < $law['long_days'] || $set['gratuity_long_after'] > $law['long_after'];
    $trim = fn (int $bp) => rtrim(rtrim(Money::toTaka($bp), '0'), '.');
@endphp
<x-layouts.panel :title="__('staff_funds.settings.title')">
    <h1 class="mb-3 text-xl font-semibold sm:text-2xl">{{ __('staff_funds.settings.title') }}</h1>
    @include('staff_funds::partials.nav', ['at' => 'settings'])
    <div class="mb-4 flex flex-wrap gap-x-4 gap-y-1 text-sm">@foreach (FundSettings::PARTS as $one)@if ($one === $part)<span class="font-semibold text-gray-900" aria-current="page">{{ __('staff_funds.parts.'.$one) }}</span>@else<a href="{{ route('panel.staff_funds.settings', ['part' => $one]) }}" class="btn-link !px-0">{{ __('staff_funds.parts.'.$one) }}</a>@endif @endforeach</div>
    <p class="card mb-3 !mt-0 max-w-4xl border-amber-300 bg-amber-50 text-sm text-amber-900">{{ __('staff_funds.law_open') }} {{ __('staff_funds.source', ['source' => FundSettings::LAW[$part], 'day' => Display::date(Carbon::parse(FundSettings::LAW['read_on']))]) }}</p>
    <form method="POST" action="{{ route('panel.staff_funds.settings.save', $part) }}" class="max-w-4xl space-y-4" novalidate>
        @csrf @method('PUT')
        <section class="card !mt-0">
            <h2 class="mb-1 font-semibold">{{ __('staff_funds.parts.'.$part) }}</h2><p class="help mb-2">{{ $h($part) }}</p>
            @if ($part === 'tax')
                <p class="text-sm">{{ __('staff_funds.settings.tax_year') }}: @if ($taxYear)<span class="font-medium">{{ $taxYear->label() }}</span> · @include('staff_funds::salary_tax_years._state', ['salaryTaxYear' => $taxYear])@else<span class="text-amber-800">{{ __('salary_tax.no_year') }}</span>@endif</p>
            @elseif ($part === 'pf')
                <div class="grid gap-4 sm:grid-cols-3"><x-form.number name="pf_own" :label="$f('pf_own')" :value="$trim($set['pf_own_bp'])" required /><x-form.number name="pf_business" :label="$f('pf_business')" :value="$trim($set['pf_business_bp'])" required /><x-form.number name="pf_min_months" :label="$f('pf_min_months')" :value="$set['pf_min_months']" :decimals="0" required /></div>
                @if ($odd)<p class="mt-2 text-sm text-amber-800">{{ $h('pf_odd') }}</p>@endif
                <h3 class="mb-1 mt-5 font-medium">{{ __('staff_funds.settings.vesting') }}</h3><p class="help mb-2">{{ $h('vesting') }}</p>
                @error('vest_years')<p class="error mb-2">{{ $message }}</p>@enderror
                <div class="grid max-w-xl grid-cols-2 gap-x-4 gap-y-2"><p class="label">{{ $f('vest_years') }}</p><p class="label">{{ $f('vest_percent') }}</p>
                    @for ($i = 0; $i < FundSettingsRequest::STEPS; $i++)<x-form.number :name="'vest_years['.$i.']'" :value="$set['pf_vesting'][$i][0] ?? null" :decimals="0" :aria-label="$f('vest_years')" /><x-form.number :name="'vest_percent['.$i.']'" :value="$set['pf_vesting'][$i][1] ?? null" :decimals="0" :aria-label="$f('vest_percent')" />@endfor</div>
            @else
                <div class="grid gap-4 sm:grid-cols-2">@foreach (['gratuity_days', 'gratuity_long_after', 'gratuity_long_days', 'gratuity_from_years'] as $key)<x-form.number :name="$key" :label="$f($key)" :value="$set[$key]" :decimals="0" required />@endforeach<x-form.checkbox name="gratuity_round" :label="$f('gratuity_round')" :checked="(bool) $set['gratuity_round']" /></div>
                @if ($low)<p class="mt-2 text-sm text-amber-800">{{ $h('gratuity_low') }}</p>@endif
                <div class="mt-4"><x-form.checkboxes name="gratuity_allowances" :label="$f('gratuity_allowances')" :options="$allowances" :value="$set['gratuity_allowances']" :help="$h('gratuity_allowances')" /></div>
            @endif
        </section>
        <section class="card">
            <p class="help mb-2">{{ $h('confirm') }}</p>
            <div class="grid gap-4 sm:grid-cols-2"><x-form.text name="by" :label="$f('confirmed_by')" :value="$set[$part.'_by']" maxlength="120" /><x-form.date name="day" :label="$f('confirmed_on')" :value="$set[$part.'_day']" :max="now('Asia/Dhaka')->toDateString()" /></div>
            <x-form.checkbox name="on" :label="$f('on')" :checked="(int) $set[$part.'_on'] === 1" />
        </section>
        <button type="submit" class="btn-primary">{{ __('staff_funds.settings.save') }}</button>
    </form>
</x-layouts.panel>
