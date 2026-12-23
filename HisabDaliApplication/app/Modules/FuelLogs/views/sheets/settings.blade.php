{{-- M40.02 When to warn; the tanks of each vehicle are on its own page. Needs $settings, $vehicles. Added by hand (batch 25). --}}
@php use App\Modules\Vehicles\Support\Vehicles; use App\Support\Display; @endphp
<x-layouts.panel :title="__('fuel_logs.settings.title')">
    <h1 class="mb-3 text-xl font-semibold sm:text-2xl">{{ __('fuel_logs.settings.title') }}</h1>
    @include('fuel_logs::partials.nav', ['at' => 'settings'])
    <form method="POST" action="{{ route('panel.fuel_logs.settings.save') }}" class="card mb-4 max-w-2xl space-y-4" novalidate>@csrf @method('PUT')
        <x-form.number name="warn_percent" :label="__('fuel_logs.settings.fields.warn_percent')" :decimals="0" :value="$settings['warn_percent']" required :help="__('fuel_logs.settings.warn_help')" />
        <x-form.select name="notice" :label="__('fuel_logs.settings.fields.notice')" :options="['1' => __('fuel_logs.settings.on'), '0' => __('fuel_logs.settings.off')]" :value="$settings['notice']" required />
        <x-form.number name="notice_hour" :label="__('fuel_logs.settings.fields.notice_hour')" :decimals="0" :value="$settings['notice_hour']" required :help="__('fuel_logs.settings.hour_help')" />
        <button type="submit" class="btn-primary">{{ __('ui.save') }}</button>
    </form>
    @if ($vehicles->isNotEmpty())<section class="card max-w-2xl" aria-labelledby="tanks-title"><h2 id="tanks-title" class="font-semibold">{{ __('fuel_logs.tank.title') }}</h2><p class="help">{{ __('fuel_logs.tank.help') }}</p><ul class="mt-2 divide-y divide-gray-100 text-sm">@foreach ($vehicles as $v)<li><a href="{{ route('panel.fuel_logs.vehicle', $v) }}" class="block py-2 hover:underline">{{ Vehicles::label($v) }}</a></li>@endforeach</ul></section>@endif
</x-layouts.panel>
