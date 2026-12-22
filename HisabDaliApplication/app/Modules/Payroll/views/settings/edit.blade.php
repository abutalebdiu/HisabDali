{{-- M79 The owner's rules for pay (/panel/payroll_settings). Needs $settings. Added by hand (batch 19). --}}
@php $t = fn (string $k) => __('payroll.settings.'.$k); $times = rtrim(rtrim(\App\Modules\Ledger\Support\Money::toTaka($settings['over_times']), '0'), '.'); @endphp
<x-layouts.panel :title="$t('title')">
    <h1 class="text-xl font-semibold sm:text-2xl">{{ $t('title') }}</h1>
    <p class="mb-1 mt-1 max-w-3xl text-sm text-gray-600">{{ $t('intro') }}</p>
    <p class="mb-3 text-xs text-gray-500">{{ __('payroll.law') }}</p>
    @include('hr::partials.nav', ['at' => 'payroll_settings'])
    <form method="POST" action="{{ route('panel.payroll_settings.update') }}" class="max-w-4xl space-y-4" novalidate>
        @csrf
        @method('PUT')
        <section class="card">
            <h2 class="mb-3 font-semibold">{{ $t('cuts') }}</h2>
            <div class="grid gap-4 sm:grid-cols-2">
                <x-form.select name="absence_by" :label="$t('fields.absence_by')" :options="__('payroll.absence_ways')" :value="$settings['absence_by']" required />
                <x-form.select name="cut_from" :label="$t('fields.cut_from')" :options="$t('cut_froms')" :value="$settings['cut_from']" required />
                <x-form.select name="not_marked" :label="$t('fields.not_marked')" :options="$t('unmarked')" :value="$settings['not_marked']" required />
                <x-form.number name="late_days" :label="$t('fields.late_days')" :value="$settings['late_days']" :help="$t('help.late_days')" :decimals="0" required />
                <x-form.number name="fine_max_percent" :label="$t('fields.fine_max_percent')" :value="$settings['fine_max_percent']" :help="$t('help.fine_max_percent')" :decimals="0" required />
                <x-form.checkbox name="cut_half" :label="$t('fields.cut_half')" :checked="(bool) $settings['cut_half']" />
            </div>
            <p class="help">{{ $t('help.joined') }} {{ $t('help.daily') }}</p>
        </section>
        <section class="card">
            <h2 class="mb-3 font-semibold">{{ $t('hours') }}</h2>
            <div class="grid gap-4 sm:grid-cols-3">
                <x-form.number name="day_hours" :label="$t('fields.day_hours')" :value="$settings['day_hours']" :decimals="0" required />
                <x-form.number name="month_hours" :label="$t('fields.month_hours')" :value="$settings['month_hours']" :help="$t('help.month_hours')" :decimals="0" required />
                <x-form.number name="over_times" :label="$t('fields.over_times')" :value="$times" required />
            </div>
        </section>
        <section class="card">
            <h2 class="mb-3 font-semibold">{{ $t('others') }}</h2>
            <div class="grid gap-4 sm:grid-cols-2">
                @foreach (['bonus_min_months', 'festival_max_percent', 'minimum_taka', 'pay_within_days'] as $key)
                    <x-form.number :name="$key" :label="$t('fields.'.$key)" :value="$settings[$key]" :help="\Illuminate\Support\Facades\Lang::has('payroll.settings.help.'.$key) ? $t('help.'.$key) : null" :decimals="0" required />
                @endforeach
            </div>
            <x-form.checkbox name="two_people" :label="$t('fields.two_people')" :checked="(bool) $settings['two_people']" />
        </section>
        <button type="submit" class="btn-primary">{{ __('ui.save') }}</button>
    </form>
</x-layouts.panel>
