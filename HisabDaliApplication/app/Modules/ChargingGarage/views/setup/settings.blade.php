{{-- M40.04 The rules of the garage. Needs $settings, $meters. Added by hand (batch 26). --}}
@php use App\Modules\ChargingGarage\Support\ChargingSettings; use App\Support\Access\Access; use App\Support\Display; @endphp
<x-layouts.panel :title="__('charging.nav.settings')">
    <h1 class="mb-3 text-xl font-semibold sm:text-2xl">{{ __('charging.nav.settings') }}</h1>
    @include('charging_garage::partials.nav', ['at' => 'settings'])
    <form method="POST" action="{{ route('panel.charging.settings.save') }}" class="max-w-2xl space-y-4" novalidate>
        @csrf @method('PUT')
        <section class="card grid gap-4 sm:grid-cols-2" aria-label="{{ __('charging.title') }}">
            <x-form.number name="turn_hour" :label="__('charging.fields.turn_hour')" :value="$settings['turn_hour']" :decimals="0" :help="__('charging.settings.turn_help')" required />
            <x-form.number name="back_days" :label="__('charging.fields.back_days')" :value="$settings['back_days']" :decimals="0" :help="__('charging.settings.back_help', ['max' => Display::number((int) ChargingSettings::get('back_days_max'))])" required />
            <x-form.select name="paper" :label="__('charging.fields.paper')" :options="__('charging.papers')" :value="$settings['paper']" required />
        </section>
        <section class="card" aria-labelledby="meter-title"><h2 id="meter-title" class="mb-2 font-semibold">{{ __('charging.settings.meter_title') }}</h2>
            <x-form.select name="meter_id" :label="__('charging.fields.meter_id')" :options="$meters" :value="$settings['meter_id']" :help="__('charging.settings.meter_help')" />
            @if (Access::allows('core.ledger.meter.create'))<p class="mt-2 text-sm"><a href="{{ route('panel.meters.create') }}" class="btn-link !px-0">+ {{ __('charging.settings.new_meter') }}</a></p>@endif
        </section>
        <section class="card space-y-3" aria-labelledby="notice-title"><h2 id="notice-title" class="font-semibold">{{ __('charging.settings.notice_title') }}</h2>
            <x-form.checkbox name="notice" :label="__('charging.fields.notice')" :checked="(bool) $settings['notice']" />
            <x-form.number name="notice_day" :label="__('charging.fields.notice_day')" :value="$settings['notice_day']" :decimals="0" required :help="__('charging.settings.notice_help')" />
        </section>
        <button type="submit" class="btn-primary">{{ __('ui.save') }}</button>
    </form>
</x-layouts.panel>
